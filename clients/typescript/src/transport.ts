/**
 * How the generated client reaches a Core.
 *
 * The generated module holds the capabilities and their types and nothing else; this is
 * the one hand-written part, because a request carries things no schema describes: who
 * is asking, which version of the state a write is for, and the key that makes a retry
 * recognisable.
 */

/**
 * What the site said about one answer, beyond the result itself.
 *
 * A caller hands an empty object in and reads it after the call. It is the only way a
 * conditional write can be made through this client: the validator a write needs is a
 * header of the read, and the result of a capability says nothing about the headers it
 * arrived with.
 */
export interface CoreResponseMeta {
    /** The validator of the state this answer reports, when the capability has one. */
    etag?: string;
    status?: number;
    requestId?: string;
}

/** What a caller may say about one request, beyond the input the capability takes. */
export interface CoreRequest {
    /** The validator a conditional write is for, as a read reported it. */
    ifMatch?: string;
    /** The key that makes a retry of this write recognisable. */
    idempotencyKey?: string;
    /** An AbortSignal, so a caller can give up on a slow site. */
    signal?: AbortSignal;
    /** Filled in with what the answer carried, for a caller that needs it. */
    meta?: CoreResponseMeta;
}

/** One dispatch, as the generated client describes it. */
export interface CoreCall<TOutput> {
    capability: string;
    path: string;
    method: 'GET' | 'POST';
    /** Whether the input travels in the query string rather than in a body. */
    query: boolean;
    input: unknown;
    request: CoreRequest;
}

/** An RFC 9457 problem document, as Core answers one. */
export interface CoreProblem {
    type: string;
    title: string;
    status: number;
    detail: string;
    instance: string;
    code: string;
    errors?: { path: string; code: string; message: string }[];
    retry_after?: number;
}

/** A refusal, carrying the document Core answered rather than a message of our own. */
export class CoreError extends Error {
    constructor(
        readonly problem: CoreProblem,
        readonly status: number,
        readonly requestId: string | null,
    ) {
        super(`${problem.code}: ${problem.detail}`);
        this.name = 'CoreError';
    }
}

/**
 * How a caller proves who it is.
 *
 * A cookie is what a page of wp-admin already holds: the browser sends the session
 * cookie, and WordPress asks for the nonce of that session in X-WP-Nonce so that another
 * site cannot make the browser act for the user. It is the one kind that depends on the
 * browser, which is why it is the only one that changes how the request is sent.
 */
export type CoreCredentials =
    | { kind: 'cookie'; nonce: string }
    | { kind: 'token'; token: string }
    | { kind: 'applicationPassword'; user: string; password: string }
    | { kind: 'none' };

export interface CoreTransportOptions {
    /** Where the site answers, for example https://example.test */
    baseUrl: string;
    /**
     * The REST root exactly as WordPress reports it, for a caller that is told one rather
     * than assuming it: https://example.test/wp-json/ with pretty permalinks, or
     * https://example.test/?rest_route=/ without them. When it is given, baseUrl is not
     * used to reach the REST API.
     */
    restUrl?: string;
    credentials?: CoreCredentials;
    /** The fetch to use. The global one by default, so a test can hand in its own. */
    fetch?: typeof fetch;
}

/**
 * Sends one capability call and answers what it answered.
 *
 * Every refusal is thrown as a CoreError carrying the problem document, because a
 * caller that had to read a status code to find out what went wrong would be reading
 * what the document already says.
 */
export class CoreTransport {
    private readonly baseUrl: string;
    private readonly restUrl: string | undefined;
    private readonly credentials: CoreCredentials;
    private readonly send: typeof fetch;

    constructor(options: CoreTransportOptions) {
        this.baseUrl = options.baseUrl.replace(/\/+$/, '');
        this.restUrl = options.restUrl?.replace(/\/+$/, '');
        this.credentials = options.credentials ?? { kind: 'none' };
        // A fetch is called as a plain function, never as a method of this object. Kept as
        // a property and called from there it has the transport as its receiver, and a
        // browser refuses that with "Illegal invocation" while Node does not mind. The
        // global one is read at the call, so a caller who replaces it is heard.
        this.send = (input, init) => (options.fetch ?? globalThis.fetch)(input, init);
    }

    async call<TOutput>(call: CoreCall<TOutput>): Promise<TOutput> {
        const url = new URL((this.restUrl ?? this.baseUrl + '/wp-json') + call.path);
        const headers: Record<string, string> = {
            Accept: 'application/json, application/problem+json',
            ...this.authorization(),
        };

        if (call.query) {
            for (const [name, value] of Object.entries(this.members(call.input))) {
                if (value !== undefined && value !== null) {
                    url.searchParams.set(name, String(value));
                }
            }
        } else {
            headers['Content-Type'] = 'application/json';
        }

        if (call.request.ifMatch !== undefined) {
            headers['If-Match'] = call.request.ifMatch;
        }

        if (call.request.idempotencyKey !== undefined) {
            headers['Idempotency-Key'] = call.request.idempotencyKey;
        }

        // The members are added rather than set to undefined, because the option bag
        // rejects a key that is present and undefined when the types are exact.
        const options: RequestInit = { method: call.method, headers };

        // The session cookie travels only when the browser is told to send it, and only
        // to this origin: a token or a password is a header and needs no such permission.
        if (this.credentials.kind === 'cookie') {
            options.credentials = 'same-origin';
        }

        if (!call.query) {
            options.body = JSON.stringify(call.input ?? {});
        }

        if (call.request.signal !== undefined) {
            options.signal = call.request.signal;
        }

        const response = await this.send(url.toString(), options);
        // Before the body is read, because a gateway that answered HTML rather than a
        // problem document makes the parse below throw, and the status and the request
        // id of that answer are exactly what the caller then has to report.
        CoreTransport.record(call.request.meta, response);
        const document = (await response.json()) as Record<string, unknown>;

        if (!response.ok) {
            throw new CoreError(
                document as unknown as CoreProblem,
                response.status,
                response.headers.get('X-Request-ID'),
            );
        }

        return document.data as TOutput;
    }

    /** What the answer carried, written into the object the caller handed in. */
    private static record(meta: CoreResponseMeta | undefined, response: Response): void {
        if (meta === undefined) {
            return;
        }

        meta.status = response.status;
        const etag = response.headers.get('ETag');

        if (etag !== null) {
            meta.etag = etag;
        }

        const requestId = response.headers.get('X-Request-ID');

        if (requestId !== null) {
            meta.requestId = requestId;
        }
    }

    private authorization(): Record<string, string> {
        if (this.credentials.kind === 'cookie') {
            return { 'X-WP-Nonce': this.credentials.nonce };
        }

        if (this.credentials.kind === 'token') {
            return { Authorization: 'Bearer ' + this.credentials.token };
        }

        if (this.credentials.kind === 'applicationPassword') {
            const pair = `${this.credentials.user}:${this.credentials.password}`;

            return { Authorization: 'Basic ' + btoa(pair) };
        }

        return {};
    }

    /** The members of an input, for a read that sends them in the query string. */
    private members(input: unknown): Record<string, unknown> {
        return input !== null && typeof input === 'object' ? (input as Record<string, unknown>) : {};
    }
}
