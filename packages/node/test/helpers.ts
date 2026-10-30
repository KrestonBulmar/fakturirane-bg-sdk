import { vi } from 'vitest';
import { createClient, type ClientOptions } from '../src';
import type { DocumentSaveInputDto } from '../src';

export interface RecordedRequest {
    url: string;
    method: string;
    headers: Record<string, string>;
    body: unknown;
}

export function json(
    status: number,
    body: unknown,
    headers: Record<string, string> = {},
): Response {
    return new Response(JSON.stringify(body), {
        status,
        headers: { 'Content-Type': 'application/json', ...headers },
    });
}

/** A client whose fetch answers with the given responses in order and records every request. */
export function mockClient(
    responses: Response[],
    options: Partial<ClientOptions> = {},
) {
    const requests: RecordedRequest[] = [];
    const sleep = vi.fn(async (milliseconds: number) => {
        void milliseconds;
    });
    const fetch = vi.fn(async (url: string, init?: RequestInit) => {
        requests.push({
            url,
            method: init?.method ?? 'GET',
            headers: (init?.headers ?? {}) as Record<string, string>,
            body:
                typeof init?.body === 'string'
                    ? JSON.parse(init.body)
                    : undefined,
        });

        const response = responses.shift();

        if (response === undefined) {
            throw new Error(`Unexpected request to ${url}`);
        }

        return response;
    });
    const client = createClient({ token: 'pt_test', fetch, sleep, ...options });

    return { client, fetch, requests, sleep };
}

export function failure(
    kind: string,
    errorCode: string,
    extra: Record<string, unknown> = {},
) {
    return {
        success: false,
        error: 'Refused.',
        kind,
        error_code: errorCode,
        ...extra,
    };
}

export const saveInput = {
    lineMetadata: [],
    header: {},
    supplierDisplay: {},
    recipientDisplay: {},
    financial: null,
} as unknown as DocumentSaveInputDto;

export const saved = { success: true, data: { id: 15, direction: 'out' } };

export const UUID =
    /^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/;
