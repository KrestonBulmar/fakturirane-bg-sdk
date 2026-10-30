/**
 * The README examples, type-checked by `pnpm typecheck` and kept in step by test/readme.test.ts.
 *
 * Every TypeScript block of README.md must appear here verbatim (indentation aside). The functions
 * are not run against the API.
 */
import { writeFile } from 'node:fs/promises';
import {
    createClient,
    FakturiraneApiError,
    newOperationKey,
    type DocumentSaveInput,
    type DocumentSaveInputDto,
    type FakturiraneClient,
} from '../src';

declare const client: FakturiraneClient;
declare const companyId: number;
declare const documentId: number;
declare const first: DocumentSaveInput;
declare const second: DocumentSaveInput;

export function createClients(): FakturiraneClient[] {
    // #region createClients
    const client = createClient({ token: process.env.FAKTURIRANE_TOKEN ?? '' });

    const staging = createClient({
        token: process.env.FAKTURIRANE_TOKEN ?? '',
        baseUrl: 'https://staging.example.test',
        language: 'en',
    });
    // #endregion

    // #region configureTimeouts
    const patient = createClient({
        token: process.env.FAKTURIRANE_TOKEN ?? '',
        timeoutMs: 300_000,
    });
    // #endregion

    return [client, staging, patient];
}

export async function listCompanies(): Promise<void> {
    // #region listCompanies
    const companies = await client.companies.companies({
        limit: 20,
        offset: 0,
    });

    for (const company of companies.data) {
        console.log(company.id, company.name, company.bulstat);
    }
    // #endregion
}

export async function listDocuments(): Promise<void> {
    // #region listDocuments
    const page = await client.documents.documentsIndex({
        companyId,
        direction: 'out',
        status: 'unpaid',
        dateFrom: '2026-01-01',
        order: '-invoice_date',
        limit: 50,
        offset: 0,
    });

    console.log(page.count);

    for (const row of page.data) {
        console.log(
            row.id,
            row.invoiceNumber,
            row.counterpartyName,
            row.storedTotal,
        );
    }
    // #endregion
}

export function buildDocument(): DocumentSaveInput {
    // #region buildDocument
    const party = {
        name: null,
        officeName: null,
        city: null,
        address: null,
        mol: null,
    };

    const input: DocumentSaveInputDto = {
        header: {
            type: 1, // invoice
            invoiceDate: '2026-10-30',
            supplierOfficeId: 10,
            recipientCompanyId: 20,
            recipientOfficeId: 30,
            attendDate: null,
            attendTo: null,
            paidDate: null,
            payment: { type: 2, bankId: null },
            notes: null,
            dealLocation: null,
            vatReasonId: null,
            noVatReasonId: null,
            relatedDocumentId: null,
        },
        supplierDisplay: party, // null values keep the saved names and addresses
        recipientDisplay: party,
        lineMetadata: [
            {
                key: 'line_1',
                title: 'Consulting services',
                type: 1,
                unitId: 1,
                catalogGoodId: null,
            },
        ],
        financial: {
            currency: 'EUR',
            vatPercent: '20',
            lines: [{ key: 'line_1', quantity: '1', unitPrice: '100.00' }],
        },
    };
    // #endregion

    return { expectedRevision: null, input };
}

export async function createDocument(
    input: DocumentSaveInputDto,
): Promise<void> {
    // #region createDocument
    const saved = await client.documents.documentEditorStore({
        companyId,
        documentEditorSaveRequestDto: { expectedRevision: null, input },
    });

    console.log(saved.data.id);
    // #endregion
}

export async function updateDocument(
    input: DocumentSaveInputDto,
): Promise<void> {
    // #region updateDocument
    await client.documents.documentEditorUpdate({
        companyId,
        id: documentId,
        documentEditorSaveRequestDto: { expectedRevision: 1, input },
    });
    // #endregion
}

export async function createBatch(): Promise<void> {
    // #region createBatch
    const batch = await client.documents.documentsBatch({
        companyId,
        createDocumentBatchDto: {
            documents: [
                { document: first, email: 'billing@client-a.example' },
                { document: second, email: null }, // the counterparty's address
            ],
            send: { types: ['original'] },
        },
    });

    for (const item of batch.data.documents) {
        // created | replayed | failed | unknown | not_processed
        console.log(item.index, item.status, item.number, item.operationKey);

        if (item.status === 'failed' && item.error !== null) {
            console.log(item.error.errorCode, item.error.error);
        }

        if (item.delivery !== null) {
            console.log(item.delivery.status);
        }
    }
    // #endregion
}

export async function downloadExport(): Promise<void> {
    // #region downloadExport
    const pdf = await client.documents.documentExport({
        companyId,
        id: documentId,
        format: 'pdf',
    });

    await writeFile('invoice.pdf', Buffer.from(await pdf.arrayBuffer()));
    // #endregion
}

export async function keepOperationKey(
    input: DocumentSaveInputDto,
): Promise<void> {
    // #region keepOperationKey
    const request = {
        companyId,
        documentEditorSaveRequestDto: {
            operationKey: newOperationKey(),
            expectedRevision: null,
            input,
        },
    };

    try {
        await client.documents.documentEditorStore(request);
    } catch (error) {
        if (error instanceof FakturiraneApiError) {
            throw error;
        }

        // No response: the document may or may not be saved. Sending the same request with the
        // same operation key again returns the saved document instead of saving it twice.
        await client.documents.documentEditorStore(request);
    }
    // #endregion
}

export function configureRetries(token: string): FakturiraneClient[] {
    // #region configureRetries
    const client = createClient({
        token,
        retry: {
            maxAttempts: 3, // total attempts, including the first
            maxTotalDelayMs: 30_000, // summed waits of one call
            defaultDelayMs: 1_000, // wait when Retry-After is absent
        },
    });

    const noRetries = createClient({ token, retry: false });
    // #endregion

    return [client, noRetries];
}

export async function readRateLimit(): Promise<void> {
    // #region readRateLimit
    await client.countries.countries();

    const rateLimit = client.rateLimit; // undefined until a response carried RateLimit-* headers

    if (rateLimit !== undefined) {
        console.log(rateLimit.limit, rateLimit.remaining, rateLimit.reset);
    }
    // #endregion
}

export async function handleErrors(input: DocumentSaveInputDto): Promise<void> {
    // #region handleErrors
    try {
        await client.documents.documentEditorStore({
            companyId,
            documentEditorSaveRequestDto: { expectedRevision: null, input },
        });
    } catch (error) {
        if (!(error instanceof FakturiraneApiError)) {
            throw error;
        }

        switch (error.kind) {
            case 'validation':
                for (const violation of error.errors) {
                    console.error(
                        violation.field,
                        violation.message,
                        violation.code,
                    );
                }
                break;
            case 'conflict':
                // The operation key was used with a different body, or a newer revision exists.
                break;
            case 'rate_limited':
                // Retries were exhausted, or the wait was longer than the retry options allow.
                console.error(`Retry after ${error.retryAfter} s`);
                break;
            default:
                console.error(error.status, error.errorCode, error.message);
        }

        console.error('Quote this when asking for help:', error.traceReference);
    }
    // #endregion
}
