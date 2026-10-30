import { randomUUID } from 'node:crypto';
import type {
    CreateDocumentBatchDto,
    DocumentBatchItemDto,
    DocumentEditorSaveRequestDto,
} from './generated';

/** A document save body whose `operationKey` the client fills when it is omitted. */
export type DocumentSaveInput = Omit<
    DocumentEditorSaveRequestDto,
    'operationKey'
> & {
    operationKey?: string;
};

/** A batch item whose document `operationKey` the client fills when it is omitted. */
export type DocumentBatchItemInput = Omit<DocumentBatchItemDto, 'document'> & {
    document: DocumentSaveInput;
};

/** A document batch whose per-document `operationKey`s the client fills when they are omitted. */
export type DocumentBatchInput = Omit<CreateDocumentBatchDto, 'documents'> & {
    documents: DocumentBatchItemInput[];
};

/**
 * Returns a new operation key. Generate one yourself and keep it when you may need to repeat the same
 * write later (for example after a network failure): the API then returns what it already saved.
 */
export function newOperationKey(): string {
    return randomUUID();
}

export function withOperationKey(
    body: DocumentSaveInput,
): DocumentEditorSaveRequestDto {
    return {
        ...body,
        operationKey: body.operationKey ?? newOperationKey(),
    };
}

export function withBatchOperationKeys(
    batch: DocumentBatchInput,
): CreateDocumentBatchDto {
    return {
        ...batch,
        documents: batch.documents.map((item) => ({
            ...item,
            document: withOperationKey(item.document),
        })),
    };
}

/**
 * Tells whether a JSON write body carries an operation key for everything it saves: a top-level
 * `operationKey` (document create/update) or one on every document of a batch. Only such writes are
 * safe to repeat.
 */
export function carriesOperationKeys(body: unknown): boolean {
    if (!isRecord(body)) {
        return false;
    }

    if (isOperationKey(body.operationKey)) {
        return true;
    }

    const documents = body.documents;

    return (
        Array.isArray(documents) &&
        documents.length > 0 &&
        documents.every(
            (item) =>
                isRecord(item) &&
                isRecord(item.document) &&
                isOperationKey(item.document.operationKey),
        )
    );
}

function isOperationKey(value: unknown): boolean {
    return typeof value === 'string' && value !== '';
}

function isRecord(value: unknown): value is Record<string, unknown> {
    return typeof value === 'object' && value !== null && !Array.isArray(value);
}
