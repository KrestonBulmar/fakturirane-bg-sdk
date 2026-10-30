"""The fakturirane.bg API v2 client."""

from __future__ import annotations

from collections.abc import Callable
from importlib.metadata import PackageNotFoundError, version
from types import TracebackType
from typing import Literal

import urllib3

from fakturirane_bg.documents_api import FakturiraneDocumentsApi
from fakturirane_bg.errors import FakturiraneApiError
from fakturirane_bg.generated.api.companies_api import CompaniesApi
from fakturirane_bg.generated.api.contractors_api import ContractorsApi
from fakturirane_bg.generated.api.countries_api import CountriesApi
from fakturirane_bg.generated.api.currencies_api import CurrenciesApi
from fakturirane_bg.generated.api.document_email_batches_api import DocumentEmailBatchesApi
from fakturirane_bg.generated.api.goods_api import GoodsApi
from fakturirane_bg.generated.api.owned_api import OwnedApi
from fakturirane_bg.generated.api.reports_api import ReportsApi
from fakturirane_bg.generated.api.units_api import UnitsApi
from fakturirane_bg.generated.api_client import ApiClient
from fakturirane_bg.generated.api_response import ApiResponse, T
from fakturirane_bg.generated.configuration import Configuration
from fakturirane_bg.generated.rest import RESTResponse
from fakturirane_bg.transport import (
    DEFAULT_CONNECT_TIMEOUT,
    DEFAULT_TIMEOUT,
    RateLimit,
    RetryingRESTClient,
    RetryPolicy,
    default_sleep,
)

DEFAULT_BASE_URL = "https://fakturirane.bg"
"""The API origin; the operation paths already contain ``/api/v2``."""


def _package_version() -> str:
    try:
        return version("fakturirane-bg")
    except PackageNotFoundError:
        return "0.0.0"


USER_AGENT = f"fakturirane-bg-python/{_package_version()}"


class FakturiraneApiClient(ApiClient):
    """The generated API client that raises FakturiraneApiError for every non-2xx response."""

    def response_deserialize(
        self,
        response_data: RESTResponse,
        response_types_map: dict[str, T] | None = None,
    ) -> ApiResponse[T]:
        if not 200 <= int(response_data.status) <= 299:
            raise FakturiraneApiError.from_response(response_data)

        return super().response_deserialize(response_data, response_types_map)


class FakturiraneClient:
    """The fakturirane.bg API v2 client: the generated API classes, preconfigured.

    Every API object raises FakturiraneApiError (RateLimitError for rate limits) for a non-2xx
    response. Network failures surface as the exceptions of urllib3.
    """

    def __init__(
        self,
        token: str,
        *,
        base_url: str = DEFAULT_BASE_URL,
        language: Literal["bg", "en"] | None = None,
        retry: RetryPolicy | Literal[False] | None = None,
        sleep: Callable[[float], None] | None = None,
        connect_timeout: float = DEFAULT_CONNECT_TIMEOUT,
        timeout: float = DEFAULT_TIMEOUT,
        pool_manager: urllib3.PoolManager | None = None,
    ) -> None:
        """Creates a client.

        :param token: personal API token (``pt_…``) created in the profile.
        :param base_url: API origin, without ``/api/v2``. Default ``https://fakturirane.bg``.
        :param language: response language (``Accept-Language``); the API answers in Bulgarian
            by default.
        :param retry: bounds for retrying 429/503 responses (default ``RetryPolicy()``), or
            ``False`` to never retry.
        :param sleep: waits the given seconds between retries; replace it in tests.
        :param connect_timeout: seconds to wait for a connection. Default 10.
        :param timeout: seconds to wait for the response data of one request attempt (the urllib3
            read timeout). Default 120.
        :param pool_manager: urllib3 pool manager to send requests with, for example a
            ``urllib3.ProxyManager`` or one with custom TLS settings. The client's timeouts
            apply to its requests.
        """
        if not isinstance(token, str) or token.strip() == "":
            raise ValueError("A personal API token is required.")

        self._rate_limit: RateLimit | None = None

        self.configuration = Configuration(host=base_url.rstrip("/"), access_token=token)
        self.api_client = FakturiraneApiClient(self.configuration)
        self.api_client.user_agent = USER_AGENT

        if language is not None:
            self.api_client.default_headers["Accept-Language"] = language

        self.api_client.rest_client = RetryingRESTClient(
            self.configuration,
            retry=None if retry is False else (retry if retry is not None else RetryPolicy()),
            sleep=sleep if sleep is not None else default_sleep,
            on_rate_limit=self._remember_rate_limit,
            timeout=(connect_timeout, timeout),
            pool_manager=pool_manager,
        )

        self.companies = CompaniesApi(self.api_client)
        self.contractors = ContractorsApi(self.api_client)
        self.countries = CountriesApi(self.api_client)
        self.currencies = CurrenciesApi(self.api_client)
        self.document_email_batches = DocumentEmailBatchesApi(self.api_client)
        self.documents = FakturiraneDocumentsApi(self.api_client)
        self.goods = GoodsApi(self.api_client)
        self.owned = OwnedApi(self.api_client)
        self.reports = ReportsApi(self.api_client)
        self.units = UnitsApi(self.api_client)

    @property
    def rate_limit(self) -> RateLimit | None:
        """The ``RateLimit-*`` headers of the latest response that carried them."""
        return self._rate_limit

    def close(self) -> None:
        """Closes the pooled connections."""
        self.api_client.rest_client.pool_manager.clear()

    def __enter__(self) -> FakturiraneClient:
        return self

    def __exit__(
        self,
        exc_type: type[BaseException] | None,
        exc_value: BaseException | None,
        traceback: TracebackType | None,
    ) -> None:
        self.close()

    def _remember_rate_limit(self, rate_limit: RateLimit) -> None:
        self._rate_limit = rate_limit


def create_client(
    token: str,
    *,
    base_url: str = DEFAULT_BASE_URL,
    language: Literal["bg", "en"] | None = None,
    retry: RetryPolicy | Literal[False] | None = None,
    sleep: Callable[[float], None] | None = None,
    connect_timeout: float = DEFAULT_CONNECT_TIMEOUT,
    timeout: float = DEFAULT_TIMEOUT,
    pool_manager: urllib3.PoolManager | None = None,
) -> FakturiraneClient:
    """Creates a FakturiraneClient; see its constructor for the options."""
    return FakturiraneClient(
        token,
        base_url=base_url,
        language=language,
        retry=retry,
        sleep=sleep,
        connect_timeout=connect_timeout,
        timeout=timeout,
        pool_manager=pool_manager,
    )
