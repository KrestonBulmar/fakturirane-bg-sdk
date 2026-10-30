"""Typed failures of the fakturirane.bg API."""

from __future__ import annotations

import json
from collections.abc import Mapping
from dataclasses import dataclass
from typing import Any

from fakturirane_bg.generated.rest import RESTResponse
from fakturirane_bg.transport import retry_after_seconds

KIND_BY_STATUS: Mapping[int, str] = {
    400: "malformed_request",
    401: "unauthenticated",
    403: "forbidden",
    404: "not_found",
    409: "conflict",
    422: "validation",
    429: "rate_limited",
    503: "unavailable",
}
"""The failure kind of a response that carries no failure body."""


@dataclass(frozen=True)
class FieldError:
    """One field violation of a validation failure (``errors[]`` in the failure body)."""

    field: str
    message: str
    code: str | None = None


class FakturiraneApiError(Exception):
    """An HTTP failure returned by the API.

    ``kind`` and ``error_code`` identify why; quote ``trace_reference`` when asking for help.
    ``kind`` is one of ``malformed_request``, ``validation``, ``unauthenticated``, ``not_found``,
    ``forbidden``, ``conflict``, ``rate_limited``, ``unavailable`` and ``internal``.
    """

    def __init__(
        self,
        message: str,
        *,
        status: int,
        kind: str,
        error_code: str,
        errors: list[FieldError],
        details: dict[str, bool | int | float | str | None],
        trace_reference: str | None,
        retry_after: int | None,
        response: RESTResponse,
    ) -> None:
        super().__init__(message)
        self.message = message
        self.status = status
        """HTTP status of the response."""
        self.kind = kind
        """Transport-neutral failure kind."""
        self.error_code = error_code
        """Stable machine-readable code; ``http_<status>`` without a failure body."""
        self.errors = errors
        """Field violations for ``validation`` failures."""
        self.details = details
        """Extra failure details (for example email limits)."""
        self.trace_reference = trace_reference
        """Opaque reference to quote when asking for help."""
        self.retry_after = retry_after
        """Seconds to wait before repeating the request, when the API said so."""
        self.response = response
        """The raw response (its body has already been read)."""

    @classmethod
    def from_response(cls, response: RESTResponse) -> FakturiraneApiError:
        """Builds the error of a non-2xx response; ``rate_limited`` is a RateLimitError."""
        status = int(response.status)
        body = _read_json(response)
        failure = body if _is_failure_body(body) else None
        kind = _first(_string(failure, "kind"), _kind_for_status(status))
        body_retry_after = failure.get("retry_after") if failure is not None else None
        retry_after = retry_after_seconds(response.headers)

        if retry_after is None and _is_integer(body_retry_after):
            retry_after = body_retry_after

        error_class = RateLimitError if kind == "rate_limited" else FakturiraneApiError

        return error_class(
            _first(_string(failure, "error"), f"HTTP {status}"),
            status=status,
            kind=kind,
            error_code=_first(_string(failure, "error_code"), f"http_{status}"),
            errors=_field_errors(failure.get("errors") if failure is not None else None),
            details=_details(failure.get("details") if failure is not None else None),
            trace_reference=_string(failure, "trace_reference"),
            retry_after=retry_after,
            response=response,
        )


class RateLimitError(FakturiraneApiError):
    """A rate limit was reached (``kind`` ``rate_limited``, usually 429); see ``retry_after``."""


def _first(value: str | None, fallback: str) -> str:
    return value if value is not None else fallback


def _kind_for_status(status: int) -> str:
    kind = KIND_BY_STATUS.get(status)

    if kind is not None:
        return kind

    return "internal" if status >= 500 else "malformed_request"


def _read_json(response: RESTResponse) -> Any:
    data = response.data if response.data is not None else response.read()

    try:
        return json.loads(data)
    except (TypeError, ValueError):
        return None


def _is_failure_body(body: Any) -> bool:
    return (
        isinstance(body, dict)
        and isinstance(body.get("kind"), str)
        and isinstance(body.get("error_code"), str)
    )


def _string(body: Mapping[str, Any] | None, name: str) -> str | None:
    value = body.get(name) if body is not None else None

    return value if isinstance(value, str) else None


def _is_integer(value: object) -> bool:
    return isinstance(value, int) and not isinstance(value, bool)


def _field_errors(errors: object) -> list[FieldError]:
    if not isinstance(errors, list):
        return []

    return [
        FieldError(
            field=_string(error, "field") or "",
            message=_string(error, "message") or "",
            code=_string(error, "code"),
        )
        for error in errors
        if isinstance(error, dict)
    ]


def _details(details: object) -> dict[str, bool | int | float | str | None]:
    if not isinstance(details, dict):
        return {}

    return {
        str(key): value
        for key, value in details.items()
        if value is None or isinstance(value, bool | int | float | str)
    }
