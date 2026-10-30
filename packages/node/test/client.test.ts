import { afterEach, describe, expect, it, vi } from 'vitest';
import {
    createClient,
    FakturiraneApiError,
    FetchError,
    newOperationKey,
    type DocumentEmailBatchesCreateRequest,
} from '../src';
import { createTransport } from '../src/transport';
import { failure, json, mockClient, saved, saveInput, UUID } from './helpers';

afterEach(() => {
    vi.restoreAllMocks();
});

const emailBatch: DocumentEmailBatchesCreateRequest = {
    companyId: 7,
    createDocumentEmailBatchDto: {
        documents: [{ id: 15 }],
        types: ['original'],
    },
};

describe('authentication and headers', () => {
    it('sends the personal token as a Bearer token', async () => {
        const { client, requests } = mockClient([
            json(200, { success: true, data: [] }),
        ]);

        await client.countries.countries();

        expect(requests[0]?.headers.Authorization).toBe('Bearer pt_test');
    });

    it('sends Accept-Language when a language is chosen', async () => {
        const { client, requests } = mockClient(
            [json(200, { success: true, data: [] })],
            { language: 'en' },
        );

        await client.countries.countries();

        expect(requests[0]?.headers['Accept-Language']).toBe('en');
    });

    it('requires a token', () => {
        expect(() => createClient({ token: ' ' })).toThrow(TypeError);
    });
});

describe('operation keys', () => {
    it('fills a missing operationKey on create', async () => {
        const { client, requests } = mockClient([json(201, saved)]);

        await client.documents.documentEditorStore({
            companyId: 7,
            documentEditorSaveRequestDto: {
                expectedRevision: null,
                input: saveInput,
            },
        });

        expect(requests[0]?.body).toMatchObject({
            operationKey: expect.stringMatching(UUID),
            expectedRevision: null,
        });
    });

    it('keeps the operationKey the caller passed on update', async () => {
        const operationKey = newOperationKey();
        const { client, requests } = mockClient([json(200, saved)]);

        await client.documents.documentEditorUpdate({
            companyId: 7,
            id: 15,
            documentEditorSaveRequestDto: {
                operationKey,
                expectedRevision: 3,
                input: saveInput,
            },
        });

        expect(requests[0]?.body).toMatchObject({
            operationKey,
            expectedRevision: 3,
        });
    });

    it('fills every missing key of a batch and keeps the given ones', async () => {
        const given = newOperationKey();
        const { client, requests } = mockClient([
            json(200, { success: true, data: { documents: [], limits: null } }),
        ]);
        const batch = {
            documents: [
                {
                    document: {
                        operationKey: given,
                        expectedRevision: null,
                        input: saveInput,
                    },
                },
                { document: { expectedRevision: null, input: saveInput } },
            ],
        };

        await client.documents.documentsBatch({
            companyId: 7,
            createDocumentBatchDto: batch,
        });

        const body = requests[0]?.body as {
            documents: { document: { operationKey: string } }[];
        };
        expect(body.documents[0]?.document.operationKey).toBe(given);
        expect(body.documents[1]?.document.operationKey).toMatch(UUID);
        expect(body.documents[1]?.document.operationKey).not.toBe(given);
        expect(batch.documents[1]?.document).not.toHaveProperty('operationKey');
    });
});

describe('retries', () => {
    it('repeats a read after 429, honoring Retry-After', async () => {
        const { client, fetch, sleep } = mockClient([
            json(429, failure('rate_limited', 'rate_limited'), {
                'Retry-After': '2',
            }),
            json(200, { success: true, data: [] }),
        ]);

        await client.countries.countries();

        expect(fetch).toHaveBeenCalledTimes(2);
        expect(sleep.mock.calls).toEqual([[2000]]);
    });

    it('repeats a keyed write after 503 with the same operation key', async () => {
        const { client, requests, sleep } = mockClient([
            json(503, failure('unavailable', 'unavailable'), {
                'Retry-After': '1',
            }),
            json(201, saved),
        ]);

        await client.documents.documentEditorStore({
            companyId: 7,
            documentEditorSaveRequestDto: {
                expectedRevision: null,
                input: saveInput,
            },
        });

        expect(requests).toHaveLength(2);
        expect(requests[1]?.body).toEqual(requests[0]?.body);
        expect(sleep.mock.calls).toEqual([[1000]]);
    });

    it('repeats a batch whose documents all carry operation keys', async () => {
        const { client, requests, sleep } = mockClient([
            json(503, failure('unavailable', 'unavailable'), {
                'Retry-After': '1',
            }),
            json(200, { success: true, data: { documents: [], limits: null } }),
        ]);

        await client.documents.documentsBatch({
            companyId: 7,
            createDocumentBatchDto: {
                documents: [
                    { document: { expectedRevision: null, input: saveInput } },
                ],
            },
        });

        expect(requests).toHaveLength(2);
        expect(requests[1]?.body).toEqual(requests[0]?.body);
        expect(sleep.mock.calls).toEqual([[1000]]);
    });

    it('never repeats a write without operation keys', async () => {
        const { client, fetch, sleep } = mockClient([
            json(429, failure('rate_limited', 'rate_limited'), {
                'Retry-After': '1',
            }),
        ]);

        const error = await client.documentEmailBatches
            .documentEmailBatchesCreate(emailBatch)
            .catch((caught: unknown) => caught);

        expect(fetch).toHaveBeenCalledTimes(1);
        expect(sleep).not.toHaveBeenCalled();
        expect(error).toBeInstanceOf(FakturiraneApiError);
        expect(error).toMatchObject({
            status: 429,
            kind: 'rate_limited',
            retryAfter: 1,
        });
    });

    it('never repeats other methods without operation keys', async () => {
        const fetch = vi.fn(async () => new Response(null, { status: 503 }));
        const sleep = vi.fn(async () => undefined);
        const transport = createTransport({
            fetch,
            retry: {
                maxAttempts: 3,
                maxTotalDelayMs: 30_000,
                defaultDelayMs: 1_000,
            },
            timeoutMs: 120_000,
            sleep,
            onRateLimit: () => undefined,
        });

        const response = await transport('https://fakturirane.bg/api/v2', {
            method: 'OPTIONS',
        });

        expect(response.status).toBe(503);
        expect(fetch).toHaveBeenCalledTimes(1);
        expect(sleep).not.toHaveBeenCalled();
    });

    it('does not wait longer than the total delay budget', async () => {
        const { client, fetch, sleep } = mockClient([
            json(429, failure('rate_limited', 'rate_limited'), {
                'Retry-After': '120',
            }),
        ]);

        const error = await client.countries
            .countries()
            .catch((caught: unknown) => caught);

        expect(fetch).toHaveBeenCalledTimes(1);
        expect(sleep).not.toHaveBeenCalled();
        expect(error).toMatchObject({ status: 429, retryAfter: 120 });
    });

    it('counts every wait against the total delay budget', async () => {
        const tooMany = () =>
            json(429, failure('rate_limited', 'rate_limited'), {
                'Retry-After': '20',
            });
        const { client, fetch, sleep } = mockClient([
            tooMany(),
            tooMany(),
            json(200, { success: true, data: [] }),
        ]);

        const error = await client.countries
            .countries()
            .catch((caught: unknown) => caught);

        expect(fetch).toHaveBeenCalledTimes(2);
        expect(sleep.mock.calls).toEqual([[20_000]]);
        expect(error).toMatchObject({ status: 429, retryAfter: 20 });
    });

    it('stops after the default number of attempts', async () => {
        const tooMany = () =>
            json(429, failure('rate_limited', 'rate_limited'));
        const { client, fetch, sleep } = mockClient([
            tooMany(),
            tooMany(),
            tooMany(),
            json(200, { success: true, data: [] }),
        ]);

        await expect(client.countries.countries()).rejects.toMatchObject({
            status: 429,
            kind: 'rate_limited',
        });
        expect(fetch).toHaveBeenCalledTimes(3);
        expect(sleep.mock.calls).toEqual([[1000], [1000]]);
    });

    it('stops after the configured number of attempts', async () => {
        const unavailable = () =>
            json(503, failure('unavailable', 'unavailable'));
        const { client, fetch, sleep } = mockClient(
            [unavailable(), unavailable(), unavailable()],
            { retry: { maxAttempts: 2, defaultDelayMs: 50 } },
        );

        await expect(client.countries.countries()).rejects.toMatchObject({
            status: 503,
            kind: 'unavailable',
        });
        expect(fetch).toHaveBeenCalledTimes(2);
        expect(sleep.mock.calls).toEqual([[50]]);
    });

    it('does not retry when retries are disabled', async () => {
        const { client, fetch } = mockClient(
            [json(503, failure('unavailable', 'unavailable'))],
            { retry: false },
        );

        await expect(client.countries.countries()).rejects.toBeInstanceOf(
            FakturiraneApiError,
        );
        expect(fetch).toHaveBeenCalledTimes(1);
    });

    it('does not retry other failures', async () => {
        const { client, fetch, sleep } = mockClient([
            json(500, failure('internal', 'internal')),
        ]);

        await expect(client.countries.countries()).rejects.toMatchObject({
            kind: 'internal',
        });
        expect(fetch).toHaveBeenCalledTimes(1);
        expect(sleep).not.toHaveBeenCalled();
    });

    it('rejects invalid retry bounds', () => {
        expect(() =>
            createClient({ token: 'pt_test', retry: { maxAttempts: 0 } }),
        ).toThrow(/maxAttempts/);
        expect(() =>
            createClient({ token: 'pt_test', retry: { defaultDelayMs: -1 } }),
        ).toThrow(/negative/);
    });
});

describe('timeouts', () => {
    it('limits every attempt to 120 s by default', async () => {
        const timeout = vi.spyOn(AbortSignal, 'timeout');
        const { client, fetch } = mockClient([
            json(200, { success: true, data: [] }),
        ]);

        await client.countries.countries();

        expect(timeout.mock.calls).toEqual([[120_000]]);
        expect(fetch.mock.calls[0]?.[1]?.signal).toBe(
            timeout.mock.results[0]?.value,
        );
    });

    it('aborts an attempt after the configured timeout', async () => {
        const timeout = vi.spyOn(AbortSignal, 'timeout');
        const fetch = vi.fn(
            (_url: string, init?: RequestInit) =>
                new Promise<Response>((_resolve, reject) => {
                    init?.signal?.addEventListener('abort', () =>
                        reject(init.signal?.reason),
                    );
                }),
        );
        const client = createClient({ token: 'pt_test', fetch, timeoutMs: 20 });

        const error = await client.countries
            .countries()
            .catch((caught: unknown) => caught);

        expect(timeout.mock.calls).toEqual([[20]]);
        expect(error).toBeInstanceOf(FetchError);
        expect((error as FetchError).cause).toMatchObject({
            name: 'TimeoutError',
        });
    });

    it('rejects a timeout that is not positive', () => {
        expect(() => createClient({ token: 'pt_test', timeoutMs: 0 })).toThrow(
            /timeoutMs/,
        );
    });
});

describe('errors', () => {
    it('maps the failure body', async () => {
        const { client } = mockClient([
            json(
                422,
                failure('validation', 'validation_failed', {
                    error: 'Invalid document.',
                    errors: [
                        {
                            field: 'input.header.date',
                            message: 'Required.',
                            code: 'required',
                        },
                    ],
                    trace_reference: 'tr_123',
                }),
            ),
        ]);

        const error = await client.documents
            .documentEditorStore({
                companyId: 7,
                documentEditorSaveRequestDto: {
                    expectedRevision: null,
                    input: saveInput,
                },
            })
            .catch((caught: unknown) => caught);

        expect(error).toBeInstanceOf(FakturiraneApiError);
        expect(error).toMatchObject({
            name: 'FakturiraneApiError',
            message: 'Invalid document.',
            status: 422,
            kind: 'validation',
            errorCode: 'validation_failed',
            errors: [
                {
                    field: 'input.header.date',
                    message: 'Required.',
                    code: 'required',
                },
            ],
            traceReference: 'tr_123',
            retryAfter: undefined,
        });
    });

    it('classifies a response without a failure body by its status', async () => {
        const { client } = mockClient([
            new Response('<html>Bad gateway</html>', { status: 502 }),
        ]);

        await expect(client.countries.countries()).rejects.toMatchObject({
            status: 502,
            kind: 'internal',
            errorCode: 'http_502',
            errors: [],
        });
    });
});

describe('retry-after detail', () => {
    it('reads retry_after from the body without the header', async () => {
        const { client } = mockClient(
            [
                json(
                    429,
                    failure('rate_limited', 'rate_limited', { retry_after: 7 }),
                ),
            ],
            { retry: false },
        );

        await expect(client.countries.countries()).rejects.toMatchObject({
            status: 429,
            retryAfter: 7,
        });
    });
});

describe('rate limits', () => {
    it('exposes the latest complete rate-limit headers', async () => {
        const { client } = mockClient([
            json(
                200,
                { success: true, data: [] },
                {
                    'RateLimit-Limit': '120',
                    'RateLimit-Remaining': '119',
                    'RateLimit-Reset': '42',
                },
            ),
            json(429, failure('rate_limited', 'rate_limited'), {
                'RateLimit-Limit': '120',
                'RateLimit-Remaining': '0',
                'RateLimit-Reset': '5',
                'Retry-After': '5',
            }),
            json(
                200,
                { success: true, data: [] },
                { 'RateLimit-Remaining': '7' },
            ),
        ]);

        expect(client.rateLimit).toBeUndefined();

        await client.countries.countries();
        expect(client.rateLimit).toEqual({
            limit: 120,
            remaining: 119,
            reset: 42,
        });

        await client.documentEmailBatches
            .documentEmailBatchesCreate(emailBatch)
            .catch(() => undefined);
        expect(client.rateLimit).toEqual({
            limit: 120,
            remaining: 0,
            reset: 5,
        });

        await client.countries.countries();
        expect(client.rateLimit).toEqual({
            limit: 120,
            remaining: 0,
            reset: 5,
        });
    });

    it('exposes the rate limit of a retried read', async () => {
        const { client, fetch, sleep } = mockClient([
            json(429, failure('rate_limited', 'rate_limited'), {
                'Retry-After': '2',
            }),
            json(
                200,
                { success: true, data: [] },
                {
                    'RateLimit-Limit': '120',
                    'RateLimit-Remaining': '119',
                    'RateLimit-Reset': '60',
                },
            ),
        ]);

        await client.countries.countries();

        expect(fetch).toHaveBeenCalledTimes(2);
        expect(sleep.mock.calls).toEqual([[2000]]);
        expect(client.rateLimit).toEqual({
            limit: 120,
            remaining: 119,
            reset: 60,
        });
    });
});
