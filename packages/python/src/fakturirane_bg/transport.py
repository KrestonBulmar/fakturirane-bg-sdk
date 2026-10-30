"""HTTP transport: bounded retries of 429/503 responses and the latest rate-limit headers."""

from __future__ import annotations

import math
import re
import time
from collections.abc import Callable, Mapping
from dataclasses import dataclass
from datetime import UTC, datetime
from email.utils import parsedate_to_datetime
from typing import Any

import urllib3

from fakturirane_bg.generated.configuration import Configuration
from fakturirane_bg.generated.rest import RESTClientObject, RESTResponse
from fakturirane_bg.operation_key import carries_operation_keys

_RETRYABLE_STATUSES = frozenset({429, 503})
_SAFE_METHODS = frozenset({"GET", "HEAD"})
_INTEGER = re.compile(r"[0-9]+")


@dataclass(frozen=True)
class RetryPolicy:
    """Bounds for repeating a request the API refused with 429 or 503."""

    max_attempts: int = 3
    """Total attempts including the first one."""

    max_total_delay: float = 30.0
    """Upper bound for the summed waits of one call, in seconds."""

    default_delay: float = 1.0
    """Wait used when a refused response carries no ``Retry-After``, in seconds."""

    def __post_init__(self) -> None:
        if self.max_attempts < 1:
            raise ValueError("max_attempts must be at least 1.")

        if self.max_total_delay < 0 or self.default_delay < 0:
            raise ValueError("Retry delays must not be negative.")


@dataclass(frozen=True)
class RateLimit:
    """The ``RateLimit-*`` headers of a response."""

    limit: int
    """Requests allowed in the current window."""

    remaining: int
    """Requests left in the current window."""

    reset: int
    """Seconds until the current window resets."""


DEFAULT_CONNECT_TIMEOUT = 10.0
"""Seconds to wait for a connection."""

DEFAULT_TIMEOUT = 120.0
"""Seconds to wait for the response data of one request attempt."""


class RetryingRESTClient(RESTClientObject):
    """The generated REST client with the SDK's retry rule and default timeouts.

    A 429/503 response is repeated, within the retry policy, only for reads and for writes that
    carry an operation key for everything they save. A request without its own
    ``_request_timeout`` uses the client's ``(connect, read)`` timeouts.
    """

    def __init__(
        self,
        configuration: Configuration,
        *,
        retry: RetryPolicy | None,
        sleep: Callable[[float], None],
        on_rate_limit: Callable[[RateLimit], None],
        timeout: tuple[float, float] = (DEFAULT_CONNECT_TIMEOUT, DEFAULT_TIMEOUT),
        pool_manager: urllib3.PoolManager | None = None,
    ) -> None:
        super().__init__(configuration)

        if not all(math.isfinite(value) and value > 0 for value in timeout):
            raise ValueError("Timeouts must be positive numbers of seconds.")

        if pool_manager is not None:
            self.pool_manager = pool_manager

        self._retry = retry
        self._sleep = sleep
        self._on_rate_limit = on_rate_limit
        self._timeout = timeout

    def request(
        self,
        method: str,
        url: str,
        headers: dict[str, Any] | None = None,
        body: Any = None,
        post_params: Any = None,
        _request_timeout: Any = None,
    ) -> RESTResponse:
        retry = self._retry if self._retry is not None and _is_repeatable(method, body) else None
        waited = 0.0
        attempt = 1

        while True:
            # The generated client may change the headers it is given, so every attempt gets a copy.
            response: RESTResponse = RESTClientObject.request(
                self,
                method,
                url,
                headers=dict(headers) if headers is not None else None,
                body=body,
                post_params=post_params,
                _request_timeout=_request_timeout or self._timeout,
            )
            rate_limit = read_rate_limit(response.headers)

            if rate_limit is not None:
                self._on_rate_limit(rate_limit)

            if (
                retry is None
                or response.status not in _RETRYABLE_STATUSES
                or attempt >= retry.max_attempts
            ):
                return response

            delay = _retry_after_delay(response.headers)
            delay = retry.default_delay if delay is None else delay

            if waited + delay > retry.max_total_delay:
                return response

            _discard(response)
            self._sleep(delay)
            waited += delay
            attempt += 1


def default_sleep(seconds: float) -> None:
    time.sleep(seconds)


def retry_after_seconds(headers: Mapping[str, str] | None) -> int | None:
    """Whole seconds from a ``Retry-After`` header given as seconds or as an HTTP date."""
    delay = _retry_after_delay(headers)

    return None if delay is None else math.ceil(delay)


def read_rate_limit(headers: Mapping[str, str] | None) -> RateLimit | None:
    """The ``RateLimit-*`` headers, or None unless all three are present."""
    limit = _read_integer(headers, "RateLimit-Limit")
    remaining = _read_integer(headers, "RateLimit-Remaining")
    reset = _read_integer(headers, "RateLimit-Reset")

    if limit is None or remaining is None or reset is None:
        return None

    return RateLimit(limit=limit, remaining=remaining, reset=reset)


def _retry_after_delay(headers: Mapping[str, str] | None) -> float | None:
    value = _header(headers, "Retry-After")

    if value is None or value == "":
        return None

    if _INTEGER.fullmatch(value):
        return float(value)

    try:
        date = parsedate_to_datetime(value)
    except (TypeError, ValueError):
        return None

    if date.tzinfo is None:
        date = date.replace(tzinfo=UTC)

    return max(0.0, (date - datetime.now(UTC)).total_seconds())


def _is_repeatable(method: str, body: object) -> bool:
    if method.upper() in _SAFE_METHODS:
        return True

    return carries_operation_keys(body)


def _read_integer(headers: Mapping[str, str] | None, name: str) -> int | None:
    value = _header(headers, name)

    return int(value) if value is not None and _INTEGER.fullmatch(value) else None


def _header(headers: Mapping[str, str] | None, name: str) -> str | None:
    # urllib3 response headers are case-insensitive.
    if headers is None:
        return None

    value = headers.get(name)

    return value.strip() if isinstance(value, str) else None


def _discard(response: RESTResponse) -> None:
    raw: Any = response.response

    for method in ("drain_conn", "release_conn"):
        release = getattr(raw, method, None)

        if callable(release):
            release()
