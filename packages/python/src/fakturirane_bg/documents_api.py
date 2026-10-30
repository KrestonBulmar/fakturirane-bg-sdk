"""The generated documents API with optional operation keys."""

from __future__ import annotations

from typing import Any, TypeAlias

import urllib3

from fakturirane_bg.generated.api.documents_api import DocumentsApi
from fakturirane_bg.generated.api_response import ApiResponse
from fakturirane_bg.generated.models.document_editor_store201_response import (
    DocumentEditorStore201Response,
)
from fakturirane_bg.generated.models.document_editor_update200_response import (
    DocumentEditorUpdate200Response,
)
from fakturirane_bg.generated.models.documents_batch200_response import DocumentsBatch200Response
from fakturirane_bg.operation_key import (
    DocumentBatchInput,
    DocumentSaveInput,
    with_batch_operation_keys,
    with_operation_key,
)

RequestTimeout: TypeAlias = float | tuple[float, float] | None
"""A total timeout, or a (connect, read) pair, in seconds."""


class FakturiraneDocumentsApi(DocumentsApi):
    """The generated documents API with optional operation keys.

    Create, update and batch accept the generated models or mappings with the API's JSON field
    names, and fill every missing ``operationKey`` with a new UUID, so their automatic retries never
    save twice. Pass your own key to be able to repeat the same write later. The caller's objects
    are never changed.
    """

    def document_editor_store(
        self,
        company_id: int,
        document_editor_save_request_dto: DocumentSaveInput,
        _request_timeout: RequestTimeout = None,
        _request_auth: dict[str, Any] | None = None,
        _content_type: str | None = None,
        _headers: dict[str, Any] | None = None,
        _host_index: int = 0,
    ) -> DocumentEditorStore201Response:
        return super().document_editor_store(
            company_id,
            with_operation_key(document_editor_save_request_dto),
            _request_timeout=_request_timeout,
            _request_auth=_request_auth,
            _content_type=_content_type,
            _headers=_headers,
            _host_index=_host_index,
        )

    def document_editor_store_with_http_info(
        self,
        company_id: int,
        document_editor_save_request_dto: DocumentSaveInput,
        _request_timeout: RequestTimeout = None,
        _request_auth: dict[str, Any] | None = None,
        _content_type: str | None = None,
        _headers: dict[str, Any] | None = None,
        _host_index: int = 0,
    ) -> ApiResponse[DocumentEditorStore201Response]:
        return super().document_editor_store_with_http_info(
            company_id,
            with_operation_key(document_editor_save_request_dto),
            _request_timeout=_request_timeout,
            _request_auth=_request_auth,
            _content_type=_content_type,
            _headers=_headers,
            _host_index=_host_index,
        )

    def document_editor_store_without_preload_content(
        self,
        company_id: int,
        document_editor_save_request_dto: DocumentSaveInput,
        _request_timeout: RequestTimeout = None,
        _request_auth: dict[str, Any] | None = None,
        _content_type: str | None = None,
        _headers: dict[str, Any] | None = None,
        _host_index: int = 0,
    ) -> urllib3.HTTPResponse:
        return super().document_editor_store_without_preload_content(
            company_id,
            with_operation_key(document_editor_save_request_dto),
            _request_timeout=_request_timeout,
            _request_auth=_request_auth,
            _content_type=_content_type,
            _headers=_headers,
            _host_index=_host_index,
        )

    def document_editor_update(
        self,
        company_id: int,
        id: int,
        document_editor_save_request_dto: DocumentSaveInput,
        _request_timeout: RequestTimeout = None,
        _request_auth: dict[str, Any] | None = None,
        _content_type: str | None = None,
        _headers: dict[str, Any] | None = None,
        _host_index: int = 0,
    ) -> DocumentEditorUpdate200Response:
        return super().document_editor_update(
            company_id,
            id,
            with_operation_key(document_editor_save_request_dto),
            _request_timeout=_request_timeout,
            _request_auth=_request_auth,
            _content_type=_content_type,
            _headers=_headers,
            _host_index=_host_index,
        )

    def document_editor_update_with_http_info(
        self,
        company_id: int,
        id: int,
        document_editor_save_request_dto: DocumentSaveInput,
        _request_timeout: RequestTimeout = None,
        _request_auth: dict[str, Any] | None = None,
        _content_type: str | None = None,
        _headers: dict[str, Any] | None = None,
        _host_index: int = 0,
    ) -> ApiResponse[DocumentEditorUpdate200Response]:
        return super().document_editor_update_with_http_info(
            company_id,
            id,
            with_operation_key(document_editor_save_request_dto),
            _request_timeout=_request_timeout,
            _request_auth=_request_auth,
            _content_type=_content_type,
            _headers=_headers,
            _host_index=_host_index,
        )

    def document_editor_update_without_preload_content(
        self,
        company_id: int,
        id: int,
        document_editor_save_request_dto: DocumentSaveInput,
        _request_timeout: RequestTimeout = None,
        _request_auth: dict[str, Any] | None = None,
        _content_type: str | None = None,
        _headers: dict[str, Any] | None = None,
        _host_index: int = 0,
    ) -> urllib3.HTTPResponse:
        return super().document_editor_update_without_preload_content(
            company_id,
            id,
            with_operation_key(document_editor_save_request_dto),
            _request_timeout=_request_timeout,
            _request_auth=_request_auth,
            _content_type=_content_type,
            _headers=_headers,
            _host_index=_host_index,
        )

    def documents_batch(
        self,
        company_id: int,
        create_document_batch_dto: DocumentBatchInput,
        _request_timeout: RequestTimeout = None,
        _request_auth: dict[str, Any] | None = None,
        _content_type: str | None = None,
        _headers: dict[str, Any] | None = None,
        _host_index: int = 0,
    ) -> DocumentsBatch200Response:
        return super().documents_batch(
            company_id,
            with_batch_operation_keys(create_document_batch_dto),
            _request_timeout=_request_timeout,
            _request_auth=_request_auth,
            _content_type=_content_type,
            _headers=_headers,
            _host_index=_host_index,
        )

    def documents_batch_with_http_info(
        self,
        company_id: int,
        create_document_batch_dto: DocumentBatchInput,
        _request_timeout: RequestTimeout = None,
        _request_auth: dict[str, Any] | None = None,
        _content_type: str | None = None,
        _headers: dict[str, Any] | None = None,
        _host_index: int = 0,
    ) -> ApiResponse[DocumentsBatch200Response]:
        return super().documents_batch_with_http_info(
            company_id,
            with_batch_operation_keys(create_document_batch_dto),
            _request_timeout=_request_timeout,
            _request_auth=_request_auth,
            _content_type=_content_type,
            _headers=_headers,
            _host_index=_host_index,
        )

    def documents_batch_without_preload_content(
        self,
        company_id: int,
        create_document_batch_dto: DocumentBatchInput,
        _request_timeout: RequestTimeout = None,
        _request_auth: dict[str, Any] | None = None,
        _content_type: str | None = None,
        _headers: dict[str, Any] | None = None,
        _host_index: int = 0,
    ) -> urllib3.HTTPResponse:
        return super().documents_batch_without_preload_content(
            company_id,
            with_batch_operation_keys(create_document_batch_dto),
            _request_timeout=_request_timeout,
            _request_auth=_request_auth,
            _content_type=_content_type,
            _headers=_headers,
            _host_index=_host_index,
        )
