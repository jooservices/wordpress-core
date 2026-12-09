/**
 * @jooservices/core-client: a typed client for the capabilities a JOOservices Core
 * registers, generated from the OpenAPI document that Core itself generates.
 */

export { CoreClient } from './generated.js';
export * from './generated.js';
export {
    CoreTransport,
    CoreError,
    type CoreCall,
    type CoreCredentials,
    type CoreProblem,
    type CoreRequest,
    type CoreResponseMeta,
    type CoreTransportOptions,
} from './transport.js';
