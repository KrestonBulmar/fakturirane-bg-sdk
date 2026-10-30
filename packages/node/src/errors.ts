import {
    ApiFailureBodyFromJSON,
    type ApiFailureBodyKindEnum,
    type ApiFieldError,
    type Middleware,
} from './generated';
import { retryAfterSeconds } from './transport';

/** Why the API refused a request (the failure body's `kind`). */
export type FakturiraneErrorKind = ApiFailureBodyKindEnum;

const KIND_BY_STATUS: Record<number, FakturiraneErrorKind> = {
    400: 'malformed_request',
    401: 'unauthenticated',
    403: 'forbidden',
    404: 'not_found',
    409: 'conflict',
    422: 'validation',
    429: 'rate_limited',
    503: 'unavailable',
};

/**
 * An HTTP failure returned by the API. `kind` and `errorCode` identify why; quote `traceReference`
 * when asking for help.
 */
export class FakturiraneApiError extends Error {
    override readonly name = 'FakturiraneApiError';

    constructor(
        message: string,
        /** HTTP status of the response. */
        readonly status: number,
        /** Transport-neutral failure kind. */
        readonly kind: FakturiraneErrorKind,
        /** Stable machine-readable code; `http_<status>` when the response carried no failure body. */
        readonly errorCode: string,
        /** Field violations for `validation` failures. */
        readonly errors: ApiFieldError[],
        /** Extra failure details (for example email limits). */
        readonly details: Record<string, unknown>,
        /** Opaque reference to quote when asking for help. */
        readonly traceReference: string | undefined,
        /** Seconds to wait before repeating the request, when the API said so. */
        readonly retryAfter: number | undefined,
        /** The raw response (its body has already been read). */
        readonly response: Response,
    ) {
        super(message);
    }

    static async fromResponse(
        response: Response,
    ): Promise<FakturiraneApiError> {
        const body = await readJson(response);
        const failure = isFailureBody(body)
            ? ApiFailureBodyFromJSON(body)
            : undefined;

        return new FakturiraneApiError(
            failure?.error ?? `HTTP ${response.status}`,
            response.status,
            failure?.kind ?? kindForStatus(response.status),
            failure?.errorCode ?? `http_${response.status}`,
            failure?.errors ?? [],
            failure?.details ?? {},
            failure?.traceReference,
            retryAfterSeconds(response) ?? failure?.retryAfter,
            response,
        );
    }
}

/** Turns every non-2xx response into a {@link FakturiraneApiError}. */
export const errorMiddleware: Middleware = {
    async post({ response }) {
        if (response.status < 200 || response.status >= 300) {
            throw await FakturiraneApiError.fromResponse(response);
        }

        return undefined;
    },
};

function kindForStatus(status: number): FakturiraneErrorKind {
    return (
        KIND_BY_STATUS[status] ??
        (status >= 500 ? 'internal' : 'malformed_request')
    );
}

function isFailureBody(body: unknown): boolean {
    return (
        typeof body === 'object' &&
        body !== null &&
        typeof (body as Record<string, unknown>).kind === 'string' &&
        typeof (body as Record<string, unknown>).error_code === 'string'
    );
}

async function readJson(response: Response): Promise<unknown> {
    try {
        return JSON.parse(await response.text());
    } catch {
        return undefined;
    }
}
