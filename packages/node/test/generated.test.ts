import { describe, expect, it } from 'vitest';
import { json, mockClient, saveInput } from './helpers';

describe('generated client wiring', () => {
    it('lists documents with GET, the company path and query parameters', async () => {
        const { client, requests } = mockClient([
            json(200, { success: true, direction: 'out', data: [], count: 0 }),
        ]);

        const result = await client.documents.documentsIndex({
            companyId: 7,
            limit: 10,
            types: ['1'],
        });

        expect(result.count).toBe(0);
        expect(requests).toHaveLength(1);
        expect(requests[0]?.method).toBe('GET');
        expect(requests[0]?.url).toBe(
            'https://fakturirane.bg/api/v2/companies/7/documents?types%5B%5D=1&limit=10',
        );
    });

    it('creates a document batch with POST and a JSON body', async () => {
        const { client, requests } = mockClient([
            json(200, {
                success: true,
                data: {
                    documents: [
                        {
                            index: 0,
                            operation_key: 'k',
                            status: 'created',
                            id: 1,
                            number: '0000000001',
                            error: null,
                            delivery: null,
                        },
                    ],
                    limits: null,
                },
            }),
        ]);

        const result = await client.documents.documentsBatch({
            companyId: 7,
            createDocumentBatchDto: {
                documents: [
                    {
                        document: {
                            operationKey: 'k',
                            expectedRevision: null,
                            input: saveInput,
                        },
                        email: 'a@example.com',
                    },
                ],
            },
        });

        expect(requests[0]?.method).toBe('POST');
        expect(requests[0]?.url).toBe(
            'https://fakturirane.bg/api/v2/companies/7/documents/batch',
        );
        expect(requests[0]?.headers['Content-Type']).toBe('application/json');
        expect(result.data.documents[0]?.operationKey).toBe('k');
        expect(result.data.documents[0]?.status).toBe('created');
    });

    it('uses a custom base URL without a trailing slash', async () => {
        const { client, requests } = mockClient(
            [json(200, { success: true, data: [] })],
            { baseUrl: 'https://staging.example.test/' },
        );

        await client.currencies.currencies();

        expect(requests[0]?.url).toBe(
            'https://staging.example.test/api/v2/currencies',
        );
    });
});
