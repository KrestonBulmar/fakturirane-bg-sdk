import {
    DocumentsApi,
    type ApiResponse,
    type DocumentEditorStore201Response,
    type DocumentEditorStoreRequest,
    type DocumentEditorUpdate200Response,
    type DocumentEditorUpdateRequest,
    type DocumentsBatch200Response,
    type DocumentsBatchRequest,
    type InitOverrideFunction,
} from './generated';
import {
    withBatchOperationKeys,
    withOperationKey,
    type DocumentBatchInput,
    type DocumentSaveInput,
} from './operation-key';

type Init = RequestInit | InitOverrideFunction;

export type DocumentCreateParameters = Omit<
    DocumentEditorStoreRequest,
    'documentEditorSaveRequestDto'
> & {
    documentEditorSaveRequestDto: DocumentSaveInput;
};

export type DocumentUpdateParameters = Omit<
    DocumentEditorUpdateRequest,
    'documentEditorSaveRequestDto'
> & {
    documentEditorSaveRequestDto: DocumentSaveInput;
};

export type DocumentBatchParameters = Omit<
    DocumentsBatchRequest,
    'createDocumentBatchDto'
> & {
    createDocumentBatchDto: DocumentBatchInput;
};

/**
 * The generated documents API with optional operation keys: create, update and batch fill every missing
 * `operationKey` with a new UUID, so their automatic retries never save twice. Pass your own key to be
 * able to repeat the same write later.
 */
export class FakturiraneDocumentsApi extends DocumentsApi {
    override documentEditorStoreRaw(
        parameters: DocumentCreateParameters,
        initOverrides?: Init,
    ): Promise<ApiResponse<DocumentEditorStore201Response>> {
        return super.documentEditorStoreRaw(
            withSaveKey(parameters),
            initOverrides,
        );
    }

    override documentEditorStore(
        parameters: DocumentCreateParameters,
        initOverrides?: Init,
    ): Promise<DocumentEditorStore201Response> {
        return super.documentEditorStore(
            withSaveKey(parameters),
            initOverrides,
        );
    }

    override documentEditorUpdateRaw(
        parameters: DocumentUpdateParameters,
        initOverrides?: Init,
    ): Promise<ApiResponse<DocumentEditorUpdate200Response>> {
        return super.documentEditorUpdateRaw(
            withSaveKey(parameters),
            initOverrides,
        );
    }

    override documentEditorUpdate(
        parameters: DocumentUpdateParameters,
        initOverrides?: Init,
    ): Promise<DocumentEditorUpdate200Response> {
        return super.documentEditorUpdate(
            withSaveKey(parameters),
            initOverrides,
        );
    }

    override documentsBatchRaw(
        parameters: DocumentBatchParameters,
        initOverrides?: Init,
    ): Promise<ApiResponse<DocumentsBatch200Response>> {
        return super.documentsBatchRaw(
            withBatchKeys(parameters),
            initOverrides,
        );
    }

    override documentsBatch(
        parameters: DocumentBatchParameters,
        initOverrides?: Init,
    ): Promise<DocumentsBatch200Response> {
        return super.documentsBatch(withBatchKeys(parameters), initOverrides);
    }
}

function withSaveKey<
    T extends { documentEditorSaveRequestDto: DocumentSaveInput },
>(
    parameters: T,
): T & {
    documentEditorSaveRequestDto: DocumentEditorStoreRequest['documentEditorSaveRequestDto'];
} {
    return {
        ...parameters,
        documentEditorSaveRequestDto: withOperationKey(
            parameters.documentEditorSaveRequestDto,
        ),
    };
}

function withBatchKeys(
    parameters: DocumentBatchParameters,
): DocumentsBatchRequest {
    return {
        ...parameters,
        createDocumentBatchDto: withBatchOperationKeys(
            parameters.createDocumentBatchDto,
        ),
    };
}
