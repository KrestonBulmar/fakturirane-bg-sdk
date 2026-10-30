"""Operation keys: the idempotency keys of document writes."""

from __future__ import annotations

import uuid
from collections.abc import Mapping
from typing import Any, TypeAlias, TypeVar

from fakturirane_bg.generated.models.create_document_batch_dto import CreateDocumentBatchDto
from fakturirane_bg.generated.models.document_batch_item_dto import DocumentBatchItemDto
from fakturirane_bg.generated.models.document_editor_save_request_dto import (
    DocumentEditorSaveRequestDto,
)

DocumentSaveInput: TypeAlias = DocumentEditorSaveRequestDto | Mapping[str, Any]
"""A document save body: the generated model, or a mapping with the API's JSON field names
whose ``operationKey`` the client fills when it is omitted."""

DocumentBatchItemInput: TypeAlias = DocumentBatchItemDto | Mapping[str, Any]
"""A batch item: the generated model, or a mapping whose ``document`` may omit ``operationKey``."""

DocumentBatchInput: TypeAlias = CreateDocumentBatchDto | Mapping[str, Any]
"""A document batch: the generated model, or a mapping whose documents may omit ``operationKey``."""

_OPERATION_KEY = "operationKey"

_Model = TypeVar("_Model")


def new_operation_key() -> str:
    """Returns a new operation key (UUID v4).

    Generate one yourself and keep it when you may need to repeat the same write later (for example
    after a network failure): the API then returns what it already saved instead of saving again.
    """
    return str(uuid.uuid4())


def with_operation_key(body: DocumentSaveInput) -> DocumentEditorSaveRequestDto:
    """Returns the save body as the generated model, with a new operation key when it has none.

    The caller's object is never changed, and a key the caller passed is kept.
    """
    if isinstance(body, DocumentEditorSaveRequestDto):
        if getattr(body, "operation_key", None) is not None:
            return body

        return body.model_copy(update={"operation_key": uuid.UUID(new_operation_key())})

    data = dict(body)

    if not _is_operation_key(data.get(_OPERATION_KEY)):
        data[_OPERATION_KEY] = new_operation_key()

    return _require(DocumentEditorSaveRequestDto.from_dict(data))


def with_batch_operation_keys(batch: DocumentBatchInput) -> CreateDocumentBatchDto:
    """Returns the batch as the generated model, with a new operation key for every document
    that has none. The caller's objects are never changed, and keys the caller passed are kept."""
    if isinstance(batch, CreateDocumentBatchDto):
        return batch.model_copy(
            update={"documents": [_with_item_operation_key(item) for item in batch.documents]},
        )

    data = dict(batch)
    documents = data.get("documents")

    if isinstance(documents, list | tuple):
        data["documents"] = [_with_item_operation_key(item) for item in documents]

    return _require(CreateDocumentBatchDto.from_dict(data))


def carries_operation_keys(body: object) -> bool:
    """Tells whether a JSON write body carries an operation key for everything it saves.

    That is a top-level ``operationKey`` (document create and update) or one on every document of a
    batch. Only such writes are safe to repeat.
    """
    if not isinstance(body, Mapping):
        return False

    if _is_operation_key(body.get(_OPERATION_KEY)):
        return True

    documents = body.get("documents")

    return (
        isinstance(documents, list | tuple)
        and len(documents) > 0
        and all(
            isinstance(item, Mapping)
            and isinstance(item.get("document"), Mapping)
            and _is_operation_key(item["document"].get(_OPERATION_KEY))
            for item in documents
        )
    )


def _with_item_operation_key(item: object) -> DocumentBatchItemDto:
    if isinstance(item, DocumentBatchItemDto):
        return item.model_copy(update={"document": with_operation_key(item.document)})

    if not isinstance(item, Mapping):
        # Invalid items are refused by the generated model's validation.
        return DocumentBatchItemDto.model_validate(item)

    data = dict(item)
    document = data.get("document")

    if isinstance(document, DocumentEditorSaveRequestDto | Mapping):
        data["document"] = with_operation_key(document)

    return _require(DocumentBatchItemDto.from_dict(data))


def _is_operation_key(value: object) -> bool:
    return isinstance(value, str | uuid.UUID) and str(value) != ""


def _require(model: _Model | None) -> _Model:
    # The generated from_dict returns None only for a None input, which the callers never pass.
    if model is None:
        raise ValueError("Expected a request body.")

    return model
