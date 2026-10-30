"""Official Python client for the fakturirane.bg API v2 (personal tokens).

The generated API classes and models live in :mod:`fakturirane_bg.generated`; this package adds the
preconfigured client, operation keys, bounded retries and typed failures.
"""

from fakturirane_bg.client import (
    DEFAULT_BASE_URL,
    FakturiraneApiClient,
    FakturiraneClient,
    create_client,
)
from fakturirane_bg.documents_api import FakturiraneDocumentsApi, RequestTimeout
from fakturirane_bg.errors import FakturiraneApiError, FieldError, RateLimitError
from fakturirane_bg.operation_key import (
    DocumentBatchInput,
    DocumentBatchItemInput,
    DocumentSaveInput,
    new_operation_key,
)
from fakturirane_bg.transport import RateLimit, RetryPolicy

__all__ = [
    "DEFAULT_BASE_URL",
    "DocumentBatchInput",
    "DocumentBatchItemInput",
    "DocumentSaveInput",
    "FakturiraneApiClient",
    "FakturiraneApiError",
    "FakturiraneClient",
    "FakturiraneDocumentsApi",
    "FieldError",
    "RateLimit",
    "RateLimitError",
    "RequestTimeout",
    "RetryPolicy",
    "create_client",
    "new_operation_key",
]
