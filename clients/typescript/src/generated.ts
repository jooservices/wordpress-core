/**
 * JOOservices Core REST API 1.0.0
 *
 * Generated from contracts/openapi.json by tools/generate-client. Do not edit:
 * change the capability or its schema and generate it again.
 */

import { CoreTransport, type CoreRequest } from './transport.js';

/** The input of settings.get@v1. */
export type SettingsGetV1Input = {
    key: string;
};

/** What settings.get@v1 answers. */
export type SettingsGetV1Output = {
    key: string;
    value: unknown;
};

/** The input of settings.set@v1. */
export type SettingsSetV1Input = {
    key: string;
    value: unknown;
};

/** What settings.set@v1 answers. */
export type SettingsSetV1Output = {
    key: string;
    value: unknown;
    changed: boolean;
};

/** The input of settings.list@v1. */
export type SettingsListV1Input = {
    cursor?: string;
    pageSize?: number;
};

/** What settings.list@v1 answers. */
export type SettingsListV1Output = {
    items: ({
        key: string;
        value: unknown;
    })[];
    next: string | null;
};

/** The input of settings.delete@v1. */
export type SettingsDeleteV1Input = {
    key: string;
};

/** What settings.delete@v1 answers. */
export type SettingsDeleteV1Output = {
    key: string;
};

/** The input of role.create@v1. */
export type RoleCreateV1Input = {
    slug: string;
    name: string;
    capabilities?: Record<string, boolean> | unknown[];
};

/** What role.create@v1 answers. */
export type RoleCreateV1Output = {
    slug: string;
    name: string;
    capabilities: Record<string, boolean>;
};

/** The input of role.get@v1. */
export type RoleGetV1Input = {
    slug: string;
};

/** What role.get@v1 answers. */
export type RoleGetV1Output = {
    slug: string;
    name: string;
    capabilities: Record<string, boolean>;
};

/** The input of role.update@v1. */
export type RoleUpdateV1Input = {
    slug: string;
    name?: string;
    capabilities?: Record<string, boolean> | unknown[];
};

/** What role.update@v1 answers. */
export type RoleUpdateV1Output = {
    slug: string;
    name: string;
    capabilities: Record<string, boolean>;
};

/** The input of role.delete@v1. */
export type RoleDeleteV1Input = {
    slug: string;
    reassign_to?: string;
};

/** What role.delete@v1 answers. */
export type RoleDeleteV1Output = {
    slug: string;
    deleted: boolean;
    reassigned: number;
    reassigned_to: string | null;
};

/** The input of capability.grant@v1. */
export type CapabilityGrantV1Input = {
    capability: string;
    role?: string;
    user?: number;
};

/** What capability.grant@v1 answers. */
export type CapabilityGrantV1Output = {
    target: unknown;
    role?: string;
    user?: number;
    capability: string;
    changed: boolean;
};

/** The input of capability.revoke@v1. */
export type CapabilityRevokeV1Input = {
    capability: string;
    role?: string;
    user?: number;
};

/** What capability.revoke@v1 answers. */
export type CapabilityRevokeV1Output = {
    target: unknown;
    role?: string;
    user?: number;
    capability: string;
    changed: boolean;
};

/** The input of capability.effective@v1. */
export type CapabilityEffectiveV1Input = {
    user?: unknown;
};

/** What capability.effective@v1 answers. */
export type CapabilityEffectiveV1Output = {
    user: number;
    capabilities: Record<string, unknown>;
};

/** The input of meta.get@v1. */
export type MetaGetV1Input = {
    object_type: string;
    object_id: unknown;
    key: string;
};

/** What meta.get@v1 answers. */
export type MetaGetV1Output = {
    object_type: string;
    object_id: number;
    key: string;
    value: unknown;
};

/** The input of meta.set@v1. */
export type MetaSetV1Input = {
    object_type: string;
    object_id: unknown;
    key: string;
    value: unknown;
};

/** What meta.set@v1 answers. */
export type MetaSetV1Output = {
    object_type: string;
    object_id: number;
    key: string;
    value: unknown;
    changed: boolean;
};

/** The input of meta.list@v1. */
export type MetaListV1Input = {
    object_type: string;
    object_id: unknown;
    cursor?: string;
    pageSize?: number;
};

/** What meta.list@v1 answers. */
export type MetaListV1Output = {
    items: ({
        key: string;
        registered: boolean;
        protected: boolean;
    })[];
    next: string | null;
};

/** The input of meta.delete@v1. */
export type MetaDeleteV1Input = {
    object_type: string;
    object_id: unknown;
    key: string;
    value?: unknown;
};

/** What meta.delete@v1 answers. */
export type MetaDeleteV1Output = {
    object_type: string;
    object_id: number;
    key: string;
    scope: string;
    value: unknown;
    deleted: boolean;
};

/** The input of schedule.list@v1. */
export type ScheduleListV1Input = {
    cursor?: string;
    pageSize?: number;
};

/** What schedule.list@v1 answers. */
export type ScheduleListV1Output = {
    items: ({
        hook: string;
        args: unknown[];
        nextRun: number;
        recurrence: {
            schedule: string;
            interval: number;
        } | null;
        overdue: boolean;
        overdueBy: number;
    })[];
    next: string | null;
};

/** The input of schedule.get@v1. */
export type ScheduleGetV1Input = {
    hook: string;
    args?: unknown[];
};

/** What schedule.get@v1 answers. */
export type ScheduleGetV1Output = {
    hook: string;
    args: unknown[];
    nextRun: number;
    recurrence: {
        schedule: string;
        interval: number;
    } | null;
    overdue: boolean;
    overdueBy: number;
};

/** The input of schedule.create@v1. */
export type ScheduleCreateV1Input = {
    hook: string;
    args?: unknown[];
    nextRun: number;
    recurrence: unknown;
};

/** What schedule.create@v1 answers. */
export type ScheduleCreateV1Output = {
    hook: string;
    args: unknown[];
    nextRun: number;
    recurrence: {
        schedule: string;
        interval: number;
    } | null;
    overdue: boolean;
    overdueBy: number;
};

/** The input of schedule.update@v1. */
export type ScheduleUpdateV1Input = {
    hook: string;
    args?: unknown[];
    nextRun: number;
    recurrence: unknown;
};

/** What schedule.update@v1 answers. */
export type ScheduleUpdateV1Output = {
    hook: string;
    args: unknown[];
    nextRun: number;
    recurrence: {
        schedule: string;
        interval: number;
    } | null;
    overdue: boolean;
    overdueBy: number;
};

/** The input of schedule.delete@v1. */
export type ScheduleDeleteV1Input = {
    hook: string;
    args?: unknown[];
};

/** What schedule.delete@v1 answers. */
export type ScheduleDeleteV1Output = {
    hook: string;
    args: unknown[];
    deleted: boolean;
};

/** The input of transient.get@v1. */
export type TransientGetV1Input = {
    key: string;
};

/** What transient.get@v1 answers. */
export type TransientGetV1Output = {
    key: string;
    value: unknown;
};

/** The input of transient.set@v1. */
export type TransientSetV1Input = {
    key: string;
    value: unknown;
    expiration: number;
};

/** What transient.set@v1 answers. */
export type TransientSetV1Output = {
    key: string;
    value: unknown;
    expiration: number;
};

/** The input of transient.delete@v1. */
export type TransientDeleteV1Input = {
    key: string;
};

/** What transient.delete@v1 answers. */
export type TransientDeleteV1Output = {
    key: string;
};

/** The input of cache.get@v1. */
export type CacheGetV1Input = {
    group: string;
    key: string;
};

/** What cache.get@v1 answers. */
export type CacheGetV1Output = {
    group: string;
    key: string;
    value: unknown;
};

/** The input of cache.set@v1. */
export type CacheSetV1Input = {
    group: string;
    key: string;
    value: unknown;
    ttl?: number;
};

/** What cache.set@v1 answers. */
export type CacheSetV1Output = {
    group: string;
    key: string;
    value: unknown;
};

/** The input of cache.delete@v1. */
export type CacheDeleteV1Input = {
    group: string;
    key: string;
};

/** What cache.delete@v1 answers. */
export type CacheDeleteV1Output = {
    group: string;
    key: string;
};

/** The input of cache.flush@v1. */
export type CacheFlushV1Input = {
    group?: string;
    all?: boolean;
    dry_run: boolean;
};

/** What cache.flush@v1 answers. */
export type CacheFlushV1Output = {
    dry_run: boolean;
    groups: ({
        group: string;
        count: number | null;
    })[];
};

/** The input of token.issue@v1. */
export type TokenIssueV1Input = {
    label: string;
    capabilities: string[];
    expires_in_days?: number;
};

/** What token.issue@v1 answers. */
export type TokenIssueV1Output = {
    id: number;
    token: string;
    label: string;
    capabilities: string[];
    expires_at: string | null;
};

/** The input of token.revoke@v1. */
export type TokenRevokeV1Input = {
    id: number;
};

/** What token.revoke@v1 answers. */
export type TokenRevokeV1Output = {
    id: number;
    revoked: boolean;
};

/** The input of token.list@v1. */
export type TokenListV1Input = {
    cursor?: string;
    pageSize?: number;
};

/** What token.list@v1 answers. */
export type TokenListV1Output = {
    items: ({
        id: number;
        label: string;
        account_id: number;
        capabilities: string[] | null;
        expires_at: string | null;
        last_used_at: string | null;
        created_at: string;
        revoked_at: string | null;
        revoked: boolean;
    })[];
    next: string | null;
};

/** The input of module.list@v1. */
export type ModuleListV1Input = {
    cursor?: string;
    pageSize?: number;
};

/** What module.list@v1 answers. */
export type ModuleListV1Output = {
    items: ({
        module: string;
        state: string;
        version: string;
        message: string | null;
        updated_at: string | null;
    })[];
    next: string | null;
};

/** The input of status.get@v1. */
export type StatusGetV1Input = Record<string, unknown>;

/** What status.get@v1 answers. */
export type StatusGetV1Output = {
    core: {
        version: string;
    };
    php: {
        version: string;
        minimum: string;
        supported: boolean;
    };
    wordpress: {
        version: string | null;
        minimum: string;
        supported: boolean;
    };
    schema: {
        up_to_date: boolean;
        pending: ({
            owner: string;
            ids: string[];
        })[];
    };
    container: {
        compiled: boolean;
    };
    modules: {
        total: number;
        states: Record<string, number>;
    };
};

/** The input of capability.list@v1. */
export type CapabilityListV1Input = {
    cursor?: string;
    pageSize?: number;
};

/** What capability.list@v1 answers. */
export type CapabilityListV1Output = {
    items: ({
        key: string;
        version: number;
        policy: string;
        side_effect: string;
        exposure: {
            rest: boolean;
            abilities: {
                enabled: boolean;
                show_in_rest: boolean;
            };
            wp_cli: boolean;
        };
        paginated: boolean;
        conditional_write: boolean;
        rate_limited: boolean;
        input_schema: Record<string, unknown> | boolean;
        output_schema: Record<string, unknown> | boolean;
    })[];
    next: string | null;
};

/** The input of audit.list@v1. */
export type AuditListV1Input = {
    actor?: string;
    capability?: string;
    request_id?: string;
    cursor?: string;
    pageSize?: number;
};

/** What audit.list@v1 answers. */
export type AuditListV1Output = {
    items: ({
        id: number;
        actor: string;
        capability: string;
        result: string;
        request_id: string;
        duration_ms: number;
        context: unknown;
        created_at: string;
    })[];
    next: string | null;
};

/**
 * Every capability this Core registers, one method each.
 */
export class CoreClient {
    constructor(private readonly transport: CoreTransport) {}

    /** settings.get@v1 */
    async settingsGetV1(input: SettingsGetV1Input, request: CoreRequest = {}): Promise<SettingsGetV1Output> {
        return this.transport.call<SettingsGetV1Output>({
            capability: 'settings.get@v1',
            path: '/joos/v1/capabilities/settings/get/v1',
            method: 'GET',
            query: true,
            input,
            request,
        });
    }

    /** settings.set@v1 */
    async settingsSetV1(input: SettingsSetV1Input, request: CoreRequest = {}): Promise<SettingsSetV1Output> {
        return this.transport.call<SettingsSetV1Output>({
            capability: 'settings.set@v1',
            path: '/joos/v1/capabilities/settings/set/v1',
            method: 'POST',
            query: false,
            input,
            request,
        });
    }

    /** settings.list@v1 */
    async settingsListV1(input: SettingsListV1Input, request: CoreRequest = {}): Promise<SettingsListV1Output> {
        return this.transport.call<SettingsListV1Output>({
            capability: 'settings.list@v1',
            path: '/joos/v1/capabilities/settings/list/v1',
            method: 'GET',
            query: true,
            input,
            request,
        });
    }

    /** settings.delete@v1 */
    async settingsDeleteV1(input: SettingsDeleteV1Input, request: CoreRequest = {}): Promise<SettingsDeleteV1Output> {
        return this.transport.call<SettingsDeleteV1Output>({
            capability: 'settings.delete@v1',
            path: '/joos/v1/capabilities/settings/delete/v1',
            method: 'POST',
            query: false,
            input,
            request,
        });
    }

    /** role.create@v1 */
    async roleCreateV1(input: RoleCreateV1Input, request: CoreRequest = {}): Promise<RoleCreateV1Output> {
        return this.transport.call<RoleCreateV1Output>({
            capability: 'role.create@v1',
            path: '/joos/v1/capabilities/role/create/v1',
            method: 'POST',
            query: false,
            input,
            request,
        });
    }

    /** role.get@v1 */
    async roleGetV1(input: RoleGetV1Input, request: CoreRequest = {}): Promise<RoleGetV1Output> {
        return this.transport.call<RoleGetV1Output>({
            capability: 'role.get@v1',
            path: '/joos/v1/capabilities/role/get/v1',
            method: 'GET',
            query: true,
            input,
            request,
        });
    }

    /** role.update@v1 */
    async roleUpdateV1(input: RoleUpdateV1Input, request: CoreRequest = {}): Promise<RoleUpdateV1Output> {
        return this.transport.call<RoleUpdateV1Output>({
            capability: 'role.update@v1',
            path: '/joos/v1/capabilities/role/update/v1',
            method: 'POST',
            query: false,
            input,
            request,
        });
    }

    /** role.delete@v1 */
    async roleDeleteV1(input: RoleDeleteV1Input, request: CoreRequest = {}): Promise<RoleDeleteV1Output> {
        return this.transport.call<RoleDeleteV1Output>({
            capability: 'role.delete@v1',
            path: '/joos/v1/capabilities/role/delete/v1',
            method: 'POST',
            query: false,
            input,
            request,
        });
    }

    /** capability.grant@v1 */
    async capabilityGrantV1(input: CapabilityGrantV1Input, request: CoreRequest = {}): Promise<CapabilityGrantV1Output> {
        return this.transport.call<CapabilityGrantV1Output>({
            capability: 'capability.grant@v1',
            path: '/joos/v1/capabilities/capability/grant/v1',
            method: 'POST',
            query: false,
            input,
            request,
        });
    }

    /** capability.revoke@v1 */
    async capabilityRevokeV1(input: CapabilityRevokeV1Input, request: CoreRequest = {}): Promise<CapabilityRevokeV1Output> {
        return this.transport.call<CapabilityRevokeV1Output>({
            capability: 'capability.revoke@v1',
            path: '/joos/v1/capabilities/capability/revoke/v1',
            method: 'POST',
            query: false,
            input,
            request,
        });
    }

    /** capability.effective@v1 */
    async capabilityEffectiveV1(input: CapabilityEffectiveV1Input, request: CoreRequest = {}): Promise<CapabilityEffectiveV1Output> {
        return this.transport.call<CapabilityEffectiveV1Output>({
            capability: 'capability.effective@v1',
            path: '/joos/v1/capabilities/capability/effective/v1',
            method: 'GET',
            query: true,
            input,
            request,
        });
    }

    /** meta.get@v1 */
    async metaGetV1(input: MetaGetV1Input, request: CoreRequest = {}): Promise<MetaGetV1Output> {
        return this.transport.call<MetaGetV1Output>({
            capability: 'meta.get@v1',
            path: '/joos/v1/capabilities/meta/get/v1',
            method: 'GET',
            query: true,
            input,
            request,
        });
    }

    /** meta.set@v1 */
    async metaSetV1(input: MetaSetV1Input, request: CoreRequest = {}): Promise<MetaSetV1Output> {
        return this.transport.call<MetaSetV1Output>({
            capability: 'meta.set@v1',
            path: '/joos/v1/capabilities/meta/set/v1',
            method: 'POST',
            query: false,
            input,
            request,
        });
    }

    /** meta.list@v1 */
    async metaListV1(input: MetaListV1Input, request: CoreRequest = {}): Promise<MetaListV1Output> {
        return this.transport.call<MetaListV1Output>({
            capability: 'meta.list@v1',
            path: '/joos/v1/capabilities/meta/list/v1',
            method: 'GET',
            query: true,
            input,
            request,
        });
    }

    /** meta.delete@v1 */
    async metaDeleteV1(input: MetaDeleteV1Input, request: CoreRequest = {}): Promise<MetaDeleteV1Output> {
        return this.transport.call<MetaDeleteV1Output>({
            capability: 'meta.delete@v1',
            path: '/joos/v1/capabilities/meta/delete/v1',
            method: 'POST',
            query: false,
            input,
            request,
        });
    }

    /** schedule.list@v1 */
    async scheduleListV1(input: ScheduleListV1Input, request: CoreRequest = {}): Promise<ScheduleListV1Output> {
        return this.transport.call<ScheduleListV1Output>({
            capability: 'schedule.list@v1',
            path: '/joos/v1/capabilities/schedule/list/v1',
            method: 'GET',
            query: true,
            input,
            request,
        });
    }

    /** schedule.get@v1 */
    async scheduleGetV1(input: ScheduleGetV1Input, request: CoreRequest = {}): Promise<ScheduleGetV1Output> {
        return this.transport.call<ScheduleGetV1Output>({
            capability: 'schedule.get@v1',
            path: '/joos/v1/capabilities/schedule/get/v1',
            method: 'GET',
            query: true,
            input,
            request,
        });
    }

    /** schedule.create@v1 */
    async scheduleCreateV1(input: ScheduleCreateV1Input, request: CoreRequest = {}): Promise<ScheduleCreateV1Output> {
        return this.transport.call<ScheduleCreateV1Output>({
            capability: 'schedule.create@v1',
            path: '/joos/v1/capabilities/schedule/create/v1',
            method: 'POST',
            query: false,
            input,
            request,
        });
    }

    /** schedule.update@v1 */
    async scheduleUpdateV1(input: ScheduleUpdateV1Input, request: CoreRequest = {}): Promise<ScheduleUpdateV1Output> {
        return this.transport.call<ScheduleUpdateV1Output>({
            capability: 'schedule.update@v1',
            path: '/joos/v1/capabilities/schedule/update/v1',
            method: 'POST',
            query: false,
            input,
            request,
        });
    }

    /** schedule.delete@v1 */
    async scheduleDeleteV1(input: ScheduleDeleteV1Input, request: CoreRequest = {}): Promise<ScheduleDeleteV1Output> {
        return this.transport.call<ScheduleDeleteV1Output>({
            capability: 'schedule.delete@v1',
            path: '/joos/v1/capabilities/schedule/delete/v1',
            method: 'POST',
            query: false,
            input,
            request,
        });
    }

    /** transient.get@v1 */
    async transientGetV1(input: TransientGetV1Input, request: CoreRequest = {}): Promise<TransientGetV1Output> {
        return this.transport.call<TransientGetV1Output>({
            capability: 'transient.get@v1',
            path: '/joos/v1/capabilities/transient/get/v1',
            method: 'GET',
            query: true,
            input,
            request,
        });
    }

    /** transient.set@v1 */
    async transientSetV1(input: TransientSetV1Input, request: CoreRequest = {}): Promise<TransientSetV1Output> {
        return this.transport.call<TransientSetV1Output>({
            capability: 'transient.set@v1',
            path: '/joos/v1/capabilities/transient/set/v1',
            method: 'POST',
            query: false,
            input,
            request,
        });
    }

    /** transient.delete@v1 */
    async transientDeleteV1(input: TransientDeleteV1Input, request: CoreRequest = {}): Promise<TransientDeleteV1Output> {
        return this.transport.call<TransientDeleteV1Output>({
            capability: 'transient.delete@v1',
            path: '/joos/v1/capabilities/transient/delete/v1',
            method: 'POST',
            query: false,
            input,
            request,
        });
    }

    /** cache.get@v1 */
    async cacheGetV1(input: CacheGetV1Input, request: CoreRequest = {}): Promise<CacheGetV1Output> {
        return this.transport.call<CacheGetV1Output>({
            capability: 'cache.get@v1',
            path: '/joos/v1/capabilities/cache/get/v1',
            method: 'GET',
            query: true,
            input,
            request,
        });
    }

    /** cache.set@v1 */
    async cacheSetV1(input: CacheSetV1Input, request: CoreRequest = {}): Promise<CacheSetV1Output> {
        return this.transport.call<CacheSetV1Output>({
            capability: 'cache.set@v1',
            path: '/joos/v1/capabilities/cache/set/v1',
            method: 'POST',
            query: false,
            input,
            request,
        });
    }

    /** cache.delete@v1 */
    async cacheDeleteV1(input: CacheDeleteV1Input, request: CoreRequest = {}): Promise<CacheDeleteV1Output> {
        return this.transport.call<CacheDeleteV1Output>({
            capability: 'cache.delete@v1',
            path: '/joos/v1/capabilities/cache/delete/v1',
            method: 'POST',
            query: false,
            input,
            request,
        });
    }

    /** cache.flush@v1 */
    async cacheFlushV1(input: CacheFlushV1Input, request: CoreRequest = {}): Promise<CacheFlushV1Output> {
        return this.transport.call<CacheFlushV1Output>({
            capability: 'cache.flush@v1',
            path: '/joos/v1/capabilities/cache/flush/v1',
            method: 'POST',
            query: false,
            input,
            request,
        });
    }

    /** token.issue@v1 */
    async tokenIssueV1(input: TokenIssueV1Input, request: CoreRequest = {}): Promise<TokenIssueV1Output> {
        return this.transport.call<TokenIssueV1Output>({
            capability: 'token.issue@v1',
            path: '/joos/v1/capabilities/token/issue/v1',
            method: 'POST',
            query: false,
            input,
            request,
        });
    }

    /** token.revoke@v1 */
    async tokenRevokeV1(input: TokenRevokeV1Input, request: CoreRequest = {}): Promise<TokenRevokeV1Output> {
        return this.transport.call<TokenRevokeV1Output>({
            capability: 'token.revoke@v1',
            path: '/joos/v1/capabilities/token/revoke/v1',
            method: 'POST',
            query: false,
            input,
            request,
        });
    }

    /** token.list@v1 */
    async tokenListV1(input: TokenListV1Input, request: CoreRequest = {}): Promise<TokenListV1Output> {
        return this.transport.call<TokenListV1Output>({
            capability: 'token.list@v1',
            path: '/joos/v1/capabilities/token/list/v1',
            method: 'GET',
            query: true,
            input,
            request,
        });
    }

    /** module.list@v1 */
    async moduleListV1(input: ModuleListV1Input, request: CoreRequest = {}): Promise<ModuleListV1Output> {
        return this.transport.call<ModuleListV1Output>({
            capability: 'module.list@v1',
            path: '/joos/v1/capabilities/module/list/v1',
            method: 'GET',
            query: true,
            input,
            request,
        });
    }

    /** status.get@v1 */
    async statusGetV1(input: StatusGetV1Input, request: CoreRequest = {}): Promise<StatusGetV1Output> {
        return this.transport.call<StatusGetV1Output>({
            capability: 'status.get@v1',
            path: '/joos/v1/capabilities/status/get/v1',
            method: 'GET',
            query: true,
            input,
            request,
        });
    }

    /** capability.list@v1 */
    async capabilityListV1(input: CapabilityListV1Input, request: CoreRequest = {}): Promise<CapabilityListV1Output> {
        return this.transport.call<CapabilityListV1Output>({
            capability: 'capability.list@v1',
            path: '/joos/v1/capabilities/capability/list/v1',
            method: 'GET',
            query: true,
            input,
            request,
        });
    }

    /** audit.list@v1 */
    async auditListV1(input: AuditListV1Input, request: CoreRequest = {}): Promise<AuditListV1Output> {
        return this.transport.call<AuditListV1Output>({
            capability: 'audit.list@v1',
            path: '/joos/v1/capabilities/audit/list/v1',
            method: 'GET',
            query: true,
            input,
            request,
        });
    }
}

/**
 * The method that runs each capability, by its exact key. A key cannot be recovered from a method name,
 * because the name is the key with its punctuation folded away.
 */
export const CAPABILITY_METHODS = {
    'settings.get@v1': 'settingsGetV1',
    'settings.set@v1': 'settingsSetV1',
    'settings.list@v1': 'settingsListV1',
    'settings.delete@v1': 'settingsDeleteV1',
    'role.create@v1': 'roleCreateV1',
    'role.get@v1': 'roleGetV1',
    'role.update@v1': 'roleUpdateV1',
    'role.delete@v1': 'roleDeleteV1',
    'capability.grant@v1': 'capabilityGrantV1',
    'capability.revoke@v1': 'capabilityRevokeV1',
    'capability.effective@v1': 'capabilityEffectiveV1',
    'meta.get@v1': 'metaGetV1',
    'meta.set@v1': 'metaSetV1',
    'meta.list@v1': 'metaListV1',
    'meta.delete@v1': 'metaDeleteV1',
    'schedule.list@v1': 'scheduleListV1',
    'schedule.get@v1': 'scheduleGetV1',
    'schedule.create@v1': 'scheduleCreateV1',
    'schedule.update@v1': 'scheduleUpdateV1',
    'schedule.delete@v1': 'scheduleDeleteV1',
    'transient.get@v1': 'transientGetV1',
    'transient.set@v1': 'transientSetV1',
    'transient.delete@v1': 'transientDeleteV1',
    'cache.get@v1': 'cacheGetV1',
    'cache.set@v1': 'cacheSetV1',
    'cache.delete@v1': 'cacheDeleteV1',
    'cache.flush@v1': 'cacheFlushV1',
    'token.issue@v1': 'tokenIssueV1',
    'token.revoke@v1': 'tokenRevokeV1',
    'token.list@v1': 'tokenListV1',
    'module.list@v1': 'moduleListV1',
    'status.get@v1': 'statusGetV1',
    'capability.list@v1': 'capabilityListV1',
    'audit.list@v1': 'auditListV1',
} as const satisfies Record<string, keyof CoreClient>;
