import type { FetchAPI } from './generated';
import { carriesOperationKeys } from './operation-key';

/** Bounds for repeating a request the API refused with 429 or 503. */
export interface RetryOptions {
    /** Total attempts including the first one. Default 3. */
    maxAttempts?: number;
    /** Upper bound for the summed waits of one call, in milliseconds. Default 30 000. */
    maxTotalDelayMs?: number;
    /** Wait used when a refused response carries no `Retry-After`, in milliseconds. Default 1 000. */
    defaultDelayMs?: number;
}

/** The `RateLimit-*` headers of the latest response that carried them. */
export interface RateLimit {
    /** Requests allowed in the current window. */
    limit: number;
    /** Requests left in the current window. */
    remaining: number;
    /** Seconds until the current window resets. */
    reset: number;
}

export interface TransportOptions {
    fetch: FetchAPI;
    retry: Required<RetryOptions> | false;
    timeoutMs: number;
    sleep: (milliseconds: number) => Promise<void>;
    onRateLimit: (rateLimit: RateLimit) => void;
}

export const DEFAULT_RETRY: Required<RetryOptions> = {
    maxAttempts: 3,
    maxTotalDelayMs: 30_000,
    defaultDelayMs: 1_000,
};

/** Default time limit of one request attempt, in milliseconds. */
export const DEFAULT_TIMEOUT_MS = 120_000;

const RETRYABLE_STATUSES = new Set([429, 503]);
const SAFE_METHODS = new Set(['GET', 'HEAD']);

export const defaultSleep = (milliseconds: number): Promise<void> =>
    new Promise((resolve) => setTimeout(resolve, milliseconds));

/** Applies the defaults to the retry options and rejects invalid bounds. */
export function resolveRetry(
    retry: RetryOptions | false | undefined,
): Required<RetryOptions> | false {
    if (retry === false) {
        return false;
    }

    const resolved = { ...DEFAULT_RETRY, ...retry };

    if (!Number.isInteger(resolved.maxAttempts) || resolved.maxAttempts < 1) {
        throw new RangeError('maxAttempts must be an integer of at least 1.');
    }

    if (!(resolved.maxTotalDelayMs >= 0) || !(resolved.defaultDelayMs >= 0)) {
        throw new RangeError('Retry delays must not be negative.');
    }

    return resolved;
}

/** Applies the default request timeout and rejects one that is not a positive number. */
export function resolveTimeout(timeoutMs: number | undefined): number {
    const resolved = timeoutMs ?? DEFAULT_TIMEOUT_MS;

    if (!Number.isFinite(resolved) || resolved <= 0) {
        throw new RangeError('timeoutMs must be a positive number.');
    }

    return resolved;
}

/**
 * Wraps fetch with the client's retry rule: a 429/503 response is repeated, within the configured bounds,
 * only for reads and for writes that carry an operation key for everything they save. Every attempt is
 * aborted when it takes longer than the request timeout.
 */
export function createTransport(options: TransportOptions): FetchAPI {
    return async (url, init) => {
        const retry =
            options.retry !== false && isRepeatable(init)
                ? options.retry
                : undefined;
        let waited = 0;

        for (let attempt = 1; ; attempt++) {
            const response = await options.fetch(
                url,
                withTimeout(init, options.timeoutMs),
            );
            const rateLimit = readRateLimit(response.headers);

            if (rateLimit !== undefined) {
                options.onRateLimit(rateLimit);
            }

            if (
                retry === undefined ||
                !RETRYABLE_STATUSES.has(response.status) ||
                attempt >= retry.maxAttempts
            ) {
                return response;
            }

            const delay =
                retryAfterMilliseconds(response) ?? retry.defaultDelayMs;

            if (waited + delay > retry.maxTotalDelayMs) {
                return response;
            }

            await response.body?.cancel().catch(() => undefined);
            await options.sleep(delay);
            waited += delay;
        }
    };
}

function withTimeout(
    init: RequestInit | undefined,
    timeoutMs: number,
): RequestInit {
    const timeout = AbortSignal.timeout(timeoutMs);
    const signal = init?.signal;

    return {
        ...init,
        signal:
            signal === undefined || signal === null
                ? timeout
                : eitherSignal(signal, timeout),
    };
}

/** A signal that aborts when either signal aborts (`AbortSignal.any` needs Node.js 20.3). */
function eitherSignal(first: AbortSignal, second: AbortSignal): AbortSignal {
    const controller = new AbortController();

    for (const signal of [first, second]) {
        if (signal.aborted) {
            controller.abort(signal.reason);

            return controller.signal;
        }

        signal.addEventListener(
            'abort',
            () => controller.abort(signal.reason),
            {
                once: true,
            },
        );
    }

    return controller.signal;
}

/** Seconds from a `Retry-After` header given as seconds or as an HTTP date. */
export function retryAfterSeconds(response: Response): number | undefined {
    const milliseconds = retryAfterMilliseconds(response);

    return milliseconds === undefined
        ? undefined
        : Math.ceil(milliseconds / 1000);
}

function retryAfterMilliseconds(response: Response): number | undefined {
    const value = response.headers.get('Retry-After')?.trim();

    if (value === undefined || value === '') {
        return undefined;
    }

    if (/^\d+$/.test(value)) {
        return Number(value) * 1000;
    }

    const date = Date.parse(value);

    return Number.isNaN(date) ? undefined : Math.max(0, date - Date.now());
}

function isRepeatable(init: RequestInit | undefined): boolean {
    const method = (init?.method ?? 'GET').toUpperCase();

    if (SAFE_METHODS.has(method)) {
        return true;
    }

    if (typeof init?.body !== 'string') {
        return false;
    }

    try {
        return carriesOperationKeys(JSON.parse(init.body));
    } catch {
        return false;
    }
}

function readRateLimit(headers: Headers): RateLimit | undefined {
    const limit = readInteger(headers, 'RateLimit-Limit');
    const remaining = readInteger(headers, 'RateLimit-Remaining');
    const reset = readInteger(headers, 'RateLimit-Reset');

    if (limit === undefined || remaining === undefined || reset === undefined) {
        return undefined;
    }

    return { limit, remaining, reset };
}

function readInteger(headers: Headers, name: string): number | undefined {
    const value = headers.get(name)?.trim();

    return value !== undefined && /^\d+$/.test(value)
        ? Number(value)
        : undefined;
}
