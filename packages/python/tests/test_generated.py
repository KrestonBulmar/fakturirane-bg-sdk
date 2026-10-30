"""Smoke tests: the generated client builds requests with the right method, path and body."""

from __future__ import annotations

from urllib.parse import parse_qs, urlsplit

import pytest

from fakturirane_bg import FakturiraneApiError
from tests.helpers import LIST, json_response, mock_client, save_input


def test_lists_companies_with_paging() -> None:
    mock = mock_client([json_response(200, LIST)])

    mock.client.companies.companies(limit=20, offset=40)

    request = mock.requests[0]
    assert request.method == "GET"
    assert request.url == "https://fakturirane.bg/api/v2/companies?limit=20&offset=40"
    assert request.headers["Authorization"] == "Bearer pt_test"


def test_lists_documents_with_the_company_path_and_query_parameters() -> None:
    mock = mock_client([json_response(200, LIST)])

    response = mock.client.documents.documents_index_without_preload_content(
        7,
        direction="out",
        types=["1", "2"],
        limit=10,
    )

    url = urlsplit(mock.requests[0].url)
    assert response.status == 200
    assert mock.requests[0].method == "GET"
    assert url.path == "/api/v2/companies/7/documents"
    assert parse_qs(url.query) == {"direction": ["out"], "types[]": ["1", "2"], "limit": ["10"]}


def test_shows_a_document() -> None:
    mock = mock_client(
        [
            json_response(
                404, {"success": False, "error": "x", "kind": "not_found", "error_code": "x"}
            )
        ],
    )

    with pytest.raises(FakturiraneApiError):
        mock.client.documents.documents_show(5, 42)

    assert mock.requests[0].method == "GET"
    assert mock.requests[0].url == "https://fakturirane.bg/api/v2/companies/5/documents/42"


def test_creates_a_document_batch_with_post_and_a_json_body() -> None:
    mock = mock_client(
        [
            json_response(
                200,
                {
                    "success": True,
                    "data": {
                        "documents": [
                            {
                                "index": 0,
                                "operation_key": "11111111-1111-4111-8111-111111111111",
                                "status": "created",
                                "id": 1,
                                "number": "0000000001",
                                "error": None,
                                "delivery": None,
                            },
                        ],
                        "limits": None,
                    },
                },
            ),
        ],
    )

    result = mock.client.documents.documents_batch(
        7,
        {
            "documents": [
                {
                    "document": {
                        "operationKey": "11111111-1111-4111-8111-111111111111",
                        "expectedRevision": None,
                        "input": save_input(),
                    },
                    "email": "client@example.com",
                },
            ],
            "send": {"types": ["original"]},
        },
    )

    request = mock.requests[0]
    assert request.method == "POST"
    assert request.url == "https://fakturirane.bg/api/v2/companies/7/documents/batch"
    assert request.headers["Content-Type"] == "application/json"
    assert request.body["documents"][0]["email"] == "client@example.com"
    assert (
        request.body["documents"][0]["document"]["input"]["header"]["invoiceDate"] == "2026-10-30"
    )
    assert request.body["send"]["types"] == ["original"]
    assert result.data.documents[0].operation_key == "11111111-1111-4111-8111-111111111111"
    assert result.data.documents[0].status == "created"


def test_uses_a_custom_base_url_without_a_trailing_slash() -> None:
    mock = mock_client(
        [json_response(200, {"success": True, "data": []})],
        base_url="https://staging.example.test/",
    )

    mock.client.currencies.currencies()

    assert mock.requests[0].url == "https://staging.example.test/api/v2/currencies"
