"""A recording urllib3 pool manager and request fixtures for the client tests."""

from __future__ import annotations

import json
import re
from dataclasses import dataclass, field
from typing import Any

import urllib3
from urllib3.response import BaseHTTPResponse

from fakturirane_bg import FakturiraneClient, RetryPolicy, create_client

UUID = re.compile(r"^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$")


@dataclass
class RecordedRequest:
    url: str
    method: str
    headers: dict[str, str]
    body: Any
    timeout: Any


def json_response(
    status: int,
    body: object,
    headers: dict[str, str] | None = None,
) -> urllib3.HTTPResponse:
    encoded = body.encode() if isinstance(body, str) else json.dumps(body).encode()

    return urllib3.HTTPResponse(
        body=encoded,
        status=status,
        headers={"Content-Type": "application/json", **(headers or {})},
        preload_content=False,
    )


class RecordingPoolManager(urllib3.PoolManager):
    """Answers with the queued responses or exceptions and records every request."""

    def __init__(self, responses: list[urllib3.HTTPResponse | Exception]) -> None:
        super().__init__()
        self.responses = list(responses)
        self.requests: list[RecordedRequest] = []

    def urlopen(  # type: ignore[override]
        self,
        method: str,
        url: str,
        redirect: bool = True,
        **kw: Any,
    ) -> BaseHTTPResponse:
        body = kw.get("body")
        self.requests.append(
            RecordedRequest(
                url=url,
                method=method,
                headers=dict(kw.get("headers") or {}),
                body=json.loads(body) if isinstance(body, str | bytes) else None,
                timeout=kw.get("timeout"),
            ),
        )

        if not self.responses:
            raise AssertionError(f"Unexpected request to {url}")

        response = self.responses.pop(0)

        if isinstance(response, Exception):
            raise response

        return response


@dataclass
class MockClient:
    client: FakturiraneClient
    http: RecordingPoolManager
    sleeps: list[float] = field(default_factory=list)

    @property
    def requests(self) -> list[RecordedRequest]:
        return self.http.requests


def mock_client(
    responses: list[urllib3.HTTPResponse | Exception],
    *,
    base_url: str = "https://fakturirane.bg",
    language: Any = None,
    retry: RetryPolicy | bool | None = None,
    **options: Any,
) -> MockClient:
    http = RecordingPoolManager(responses)
    sleeps: list[float] = []
    client = create_client(
        "pt_test",
        base_url=base_url,
        language=language,
        retry=False if retry is False else (retry if isinstance(retry, RetryPolicy) else None),
        sleep=sleeps.append,
        pool_manager=http,
        **options,
    )

    return MockClient(client=client, http=http, sleeps=sleeps)


def failure(kind: str, error_code: str, **extra: object) -> dict[str, object]:
    return {
        "success": False,
        "error": "Refused.",
        "kind": kind,
        "error_code": error_code,
        **extra,
    }


def save_input() -> dict[str, Any]:
    """A minimal document save input with the API's JSON field names."""
    party = {"name": None, "officeName": None, "city": None, "address": None, "mol": None}

    return {
        "lineMetadata": [],
        "header": {
            "type": 1,
            "invoiceDate": "2026-10-30",
            "supplierOfficeId": None,
            "recipientCompanyId": None,
            "recipientOfficeId": None,
            "attendDate": None,
            "attendTo": None,
            "paidDate": None,
            "payment": None,
            "notes": None,
            "dealLocation": None,
            "vatReasonId": None,
            "noVatReasonId": None,
            "relatedDocumentId": None,
        },
        "supplierDisplay": party,
        "recipientDisplay": party,
        "financial": None,
    }


SAVED = {"success": True, "data": {"id": 15, "direction": "out"}}
LIST = {"success": True, "data": [], "count": 0, "filtered": 0}
