"""Behaviour of the handwritten client, ported from the PHP and Node.js test suites."""

from __future__ import annotations

from datetime import date
from typing import Any

import pytest
import urllib3

from fakturirane_bg import (
    FakturiraneApiError,
    RateLimit,
    RateLimitError,
    RetryPolicy,
    create_client,
    new_operation_key,
)
from fakturirane_bg.generated.models.create_document_batch_dto import CreateDocumentBatchDto
from fakturirane_bg.generated.models.create_document_email_batch_dto import (
    CreateDocumentEmailBatchDto,
)
from fakturirane_bg.generated.models.document_batch_item_dto import DocumentBatchItemDto
from fakturirane_bg.generated.models.document_editor_save_request_dto import (
    DocumentEditorSaveRequestDto,
)
from tests.helpers import LIST, SAVED, UUID, failure, json_response, mock_client, save_input


def email_batch() -> CreateDocumentEmailBatchDto:
    batch = CreateDocumentEmailBatchDto.from_dict(
        {"documents": [{"id": 15}], "types": ["original"]}
    )
    assert batch is not None

    return batch


class TestAuthenticationAndHeaders:
    def test_sends_the_personal_token_as_a_bearer_token(self) -> None:
        mock = mock_client([json_response(200, {"success": True, "data": []})])

        mock.client.countries.countries()

        assert mock.requests[0].headers["Authorization"] == "Bearer pt_test"

    def test_sends_the_token_to_the_configured_base_url(self) -> None:
        mock = mock_client(
            [json_response(200, LIST)],
            base_url="https://staging.example.test/",
            language="en",
        )

        # The raw variant skips decoding the list body; only the request matters here.
        mock.client.documents.documents_index_without_preload_content(5, limit=10)

        request = mock.requests[0]
        assert request.method == "GET"
        assert request.url == "https://staging.example.test/api/v2/companies/5/documents?limit=10"
        assert request.headers["Authorization"] == "Bearer pt_test"
        assert request.headers["Accept-Language"] == "en"
        assert "fakturirane-bg" in request.headers["User-Agent"]

    def test_sends_accept_language_only_when_a_language_is_chosen(self) -> None:
        mock = mock_client([json_response(200, {"success": True, "data": []})])

        mock.client.countries.countries()

        assert "Accept-Language" not in mock.requests[0].headers

    @pytest.mark.parametrize("token", ["", " "])
    def test_requires_a_token(self, token: str) -> None:
        with pytest.raises(ValueError, match="token"):
            create_client(token)

    def test_sends_date_query_values_as_calendar_dates(self) -> None:
        mock = mock_client([json_response(200, LIST)])

        mock.client.documents.documents_index_without_preload_content(5, date_from=date(2026, 1, 1))

        assert mock.requests[0].url.endswith("/documents?date_from=2026-01-01")


class TestOperationKeys:
    def test_fills_a_missing_operation_key_on_create(self) -> None:
        mock = mock_client([json_response(201, SAVED)])

        saved = mock.client.documents.document_editor_store(
            7,
            {"expectedRevision": None, "input": save_input()},
        )

        body = mock.requests[0].body
        assert UUID.match(body["operationKey"])
        assert body["expectedRevision"] is None
        assert body["input"]["lineMetadata"] == []
        assert mock.requests[0].method == "POST"
        assert mock.requests[0].url == "https://fakturirane.bg/api/v2/companies/7/documents"
        assert saved.data.id == 15

    def test_keeps_the_operation_key_the_caller_passed_on_update(self) -> None:
        operation_key = new_operation_key()
        mock = mock_client([json_response(200, SAVED)])

        mock.client.documents.document_editor_update(
            7,
            15,
            {"operationKey": operation_key, "expectedRevision": 3, "input": save_input()},
        )

        assert mock.requests[0].method == "PUT"
        assert mock.requests[0].body["operationKey"] == operation_key
        assert mock.requests[0].body["expectedRevision"] == 3

    def test_keeps_the_operation_key_of_a_generated_model(self) -> None:
        operation_key = new_operation_key()
        request = DocumentEditorSaveRequestDto.from_dict(
            {"operationKey": operation_key, "expectedRevision": None, "input": save_input()},
        )
        assert request is not None
        mock = mock_client([json_response(201, SAVED)])

        mock.client.documents.document_editor_store(7, request)

        assert mock.requests[0].body["operationKey"] == operation_key

    def test_fills_every_missing_key_of_a_batch_and_keeps_the_given_ones(self) -> None:
        given = new_operation_key()
        mock = mock_client(
            [json_response(200, {"success": True, "data": {"documents": [], "limits": None}})],
        )
        batch: dict[str, Any] = {
            "documents": [
                {
                    "document": {
                        "operationKey": given,
                        "expectedRevision": None,
                        "input": save_input(),
                    },
                },
                {
                    "document": {"expectedRevision": None, "input": save_input()},
                    "email": "client@example.com",
                },
            ],
        }

        mock.client.documents.documents_batch(7, batch)

        documents = mock.requests[0].body["documents"]
        assert documents[0]["document"]["operationKey"] == given
        assert UUID.match(documents[1]["document"]["operationKey"])
        assert documents[1]["document"]["operationKey"] != given
        assert "operationKey" not in batch["documents"][1]["document"]
        assert mock.requests[0].url == "https://fakturirane.bg/api/v2/companies/7/documents/batch"

    def test_fills_missing_keys_of_a_batch_given_as_a_model(self) -> None:
        keyed = DocumentEditorSaveRequestDto.from_dict(
            {"operationKey": new_operation_key(), "expectedRevision": None, "input": save_input()},
        )
        assert keyed is not None
        unkeyed = DocumentEditorSaveRequestDto.model_construct(
            expected_revision=None,
            input=keyed.input,
        )
        batch = CreateDocumentBatchDto.model_construct(
            documents=[
                DocumentBatchItemDto.model_construct(document=keyed),
                DocumentBatchItemDto.model_construct(document=unkeyed),
            ],
        )
        mock = mock_client(
            [json_response(200, {"success": True, "data": {"documents": [], "limits": None}})],
        )

        mock.client.documents.documents_batch(7, batch)

        documents = mock.requests[0].body["documents"]
        assert documents[0]["document"]["operationKey"] == str(keyed.operation_key)
        assert UUID.match(documents[1]["document"]["operationKey"])


class TestRetries:
    def test_repeats_a_read_after_429_honoring_retry_after(self) -> None:
        mock = mock_client(
            [
                json_response(429, failure("rate_limited", "rate_limited"), {"Retry-After": "2"}),
                json_response(200, {"success": True, "data": []}),
            ],
        )

        mock.client.countries.countries()

        assert len(mock.requests) == 2
        assert mock.sleeps == [2.0]

    def test_repeats_a_keyed_write_after_503_with_the_same_operation_key(self) -> None:
        mock = mock_client(
            [
                json_response(503, failure("unavailable", "unavailable"), {"Retry-After": "1"}),
                json_response(201, SAVED),
            ],
        )

        mock.client.documents.document_editor_store(
            7,
            {"expectedRevision": None, "input": save_input()},
        )

        assert len(mock.requests) == 2
        assert mock.requests[1].body == mock.requests[0].body
        assert mock.sleeps == [1.0]

    def test_repeats_a_batch_whose_documents_all_carry_operation_keys(self) -> None:
        mock = mock_client(
            [
                json_response(503, failure("unavailable", "unavailable"), {"Retry-After": "1"}),
                json_response(200, {"success": True, "data": {"documents": [], "limits": None}}),
            ],
        )

        mock.client.documents.documents_batch(
            7,
            {"documents": [{"document": {"expectedRevision": None, "input": save_input()}}]},
        )

        assert len(mock.requests) == 2
        assert mock.requests[1].body == mock.requests[0].body
        assert mock.sleeps == [1.0]

    def test_never_repeats_a_write_without_operation_keys(self) -> None:
        mock = mock_client(
            [
                json_response(429, failure("rate_limited", "rate_limited"), {"Retry-After": "1"}),
                json_response(202, {"success": True}),
            ],
        )

        with pytest.raises(RateLimitError) as caught:
            mock.client.document_email_batches.document_email_batches_create(7, email_batch())

        assert len(mock.requests) == 1
        assert mock.sleeps == []
        assert caught.value.status == 429
        assert caught.value.kind == "rate_limited"
        assert caught.value.retry_after == 1

    def test_never_repeats_other_methods_without_operation_keys(self) -> None:
        mock = mock_client([json_response(503, ""), json_response(200, "")])

        response = mock.client.api_client.rest_client.request(
            "OPTIONS", "https://fakturirane.bg/api/v2/countries"
        )

        assert response.status == 503
        assert len(mock.requests) == 1
        assert mock.sleeps == []

    def test_does_not_wait_longer_than_the_total_delay_budget(self) -> None:
        mock = mock_client(
            [json_response(429, failure("rate_limited", "rate_limited"), {"Retry-After": "120"})],
        )

        with pytest.raises(RateLimitError) as caught:
            mock.client.countries.countries()

        assert len(mock.requests) == 1
        assert mock.sleeps == []
        assert caught.value.status == 429
        assert caught.value.retry_after == 120

    def test_counts_every_wait_against_the_total_delay_budget(self) -> None:
        mock = mock_client(
            [
                json_response(429, failure("rate_limited", "rate_limited"), {"Retry-After": "20"}),
                json_response(429, failure("rate_limited", "rate_limited"), {"Retry-After": "20"}),
                json_response(200, {"success": True, "data": []}),
            ],
        )

        with pytest.raises(RateLimitError) as caught:
            mock.client.countries.countries()

        assert len(mock.requests) == 2
        assert mock.sleeps == [20.0]
        assert caught.value.retry_after == 20

    def test_stops_after_the_default_number_of_attempts(self) -> None:
        mock = mock_client(
            [
                json_response(429, failure("rate_limited", "rate_limited")),
                json_response(429, failure("rate_limited", "rate_limited")),
                json_response(429, failure("rate_limited", "rate_limited")),
                json_response(200, LIST),
            ],
        )

        with pytest.raises(RateLimitError) as caught:
            mock.client.documents.documents_index(5)

        assert caught.value.status == 429
        assert len(mock.requests) == 3
        assert mock.sleeps == [1.0, 1.0]

    def test_stops_after_the_configured_number_of_attempts(self) -> None:
        mock = mock_client(
            [
                json_response(503, failure("unavailable", "unavailable")),
                json_response(503, failure("unavailable", "unavailable")),
                json_response(503, failure("unavailable", "unavailable")),
            ],
            retry=RetryPolicy(max_attempts=2, default_delay=0.05),
        )

        with pytest.raises(FakturiraneApiError) as caught:
            mock.client.countries.countries()

        assert caught.value.status == 503
        assert caught.value.kind == "unavailable"
        assert len(mock.requests) == 2
        assert mock.sleeps == [0.05]

    def test_does_not_retry_when_retries_are_disabled(self) -> None:
        mock = mock_client(
            [json_response(503, failure("unavailable", "unavailable"))],
            retry=False,
        )

        with pytest.raises(FakturiraneApiError):
            mock.client.countries.countries()

        assert len(mock.requests) == 1

    def test_does_not_retry_other_failures(self) -> None:
        mock = mock_client([json_response(500, failure("internal", "internal"))])

        with pytest.raises(FakturiraneApiError) as caught:
            mock.client.countries.countries()

        assert caught.value.kind == "internal"
        assert len(mock.requests) == 1
        assert mock.sleeps == []

    def test_rejects_invalid_retry_bounds(self) -> None:
        with pytest.raises(ValueError, match="max_attempts"):
            RetryPolicy(max_attempts=0)

        with pytest.raises(ValueError, match="negative"):
            RetryPolicy(default_delay=-1)


class TestTimeouts:
    def test_uses_the_default_timeouts(self) -> None:
        mock = mock_client([json_response(200, {"success": True, "data": []})])

        mock.client.countries.countries()

        timeout = mock.requests[0].timeout
        assert isinstance(timeout, urllib3.Timeout)
        assert timeout.connect_timeout == 10.0
        assert timeout.read_timeout == 120.0

    def test_overrides_the_timeouts_through_the_client_options(self) -> None:
        mock = mock_client(
            [json_response(200, {"success": True, "data": []})],
            connect_timeout=5,
            timeout=30,
        )

        mock.client.countries.countries()

        timeout = mock.requests[0].timeout
        assert timeout.connect_timeout == 5
        assert timeout.read_timeout == 30

    def test_rejects_a_timeout_that_is_not_positive(self) -> None:
        with pytest.raises(ValueError, match="Timeouts"):
            create_client("pt_test", timeout=0)


class TestErrors:
    def test_maps_the_failure_body(self) -> None:
        mock = mock_client(
            [
                json_response(
                    422,
                    failure(
                        "validation",
                        "validation_failed",
                        error="Invalid document.",
                        errors=[
                            {
                                "field": "input.header.date",
                                "message": "Required.",
                                "code": "required",
                            },
                        ],
                        trace_reference="tr_123",
                    ),
                ),
            ],
        )

        with pytest.raises(FakturiraneApiError) as caught:
            mock.client.documents.document_editor_store(
                7,
                {"expectedRevision": None, "input": save_input()},
            )

        error = caught.value
        assert type(error) is FakturiraneApiError
        assert str(error) == "Invalid document."
        assert error.message == "Invalid document."
        assert error.status == 422
        assert error.kind == "validation"
        assert error.error_code == "validation_failed"
        assert len(error.errors) == 1
        assert error.errors[0].field == "input.header.date"
        assert error.errors[0].message == "Required."
        assert error.errors[0].code == "required"
        assert error.trace_reference == "tr_123"
        assert error.retry_after is None

    def test_classifies_a_response_without_a_failure_body_by_its_status(self) -> None:
        mock = mock_client([json_response(502, "<html>Bad gateway</html>")])

        with pytest.raises(FakturiraneApiError) as caught:
            mock.client.countries.countries()

        assert caught.value.status == 502
        assert caught.value.kind == "internal"
        assert caught.value.error_code == "http_502"
        assert caught.value.errors == []
        assert caught.value.message == "HTTP 502"

    @pytest.mark.parametrize(
        ("status", "body", "kind"),
        [
            (400, failure("malformed_request", "malformed_json"), "malformed_request"),
            (401, failure("unauthenticated", "token_invalid"), "unauthenticated"),
            (403, failure("forbidden", "right_missing"), "forbidden"),
            (404, failure("not_found", "document_not_found"), "not_found"),
            (409, failure("conflict", "revision_conflict"), "conflict"),
            (500, failure("internal", "internal_error"), "internal"),
            (502, "<html>Bad gateway</html>", "internal"),
            (404, "", "not_found"),
            (429, "", "rate_limited"),
        ],
    )
    def test_maps_each_failure_family(self, status: int, body: object, kind: str) -> None:
        mock = mock_client([json_response(status, body)], retry=False)

        with pytest.raises(FakturiraneApiError) as caught:
            mock.client.documents.documents_show(5, 42)

        assert caught.value.status == status
        assert caught.value.kind == kind
        assert isinstance(caught.value, RateLimitError) == (kind == "rate_limited")
        assert len(mock.requests) == 1

    def test_reads_retry_after_from_the_body_without_the_header(self) -> None:
        mock = mock_client(
            [json_response(429, failure("rate_limited", "rate_limited", retry_after=7))],
            retry=False,
        )

        with pytest.raises(RateLimitError) as caught:
            mock.client.countries.countries()

        assert caught.value.retry_after == 7

    def test_leaves_network_failures_to_urllib3(self) -> None:
        mock = mock_client([urllib3.exceptions.ProtocolError("Connection refused")])

        with pytest.raises(urllib3.exceptions.ProtocolError):
            mock.client.documents.documents_index(5)

        assert len(mock.requests) == 1


class TestRateLimits:
    def test_exposes_the_latest_complete_rate_limit_headers(self) -> None:
        mock = mock_client(
            [
                json_response(
                    200,
                    {"success": True, "data": []},
                    {
                        "RateLimit-Limit": "120",
                        "RateLimit-Remaining": "119",
                        "RateLimit-Reset": "42",
                    },
                ),
                json_response(
                    429,
                    failure("rate_limited", "rate_limited"),
                    {
                        "RateLimit-Limit": "120",
                        "RateLimit-Remaining": "0",
                        "RateLimit-Reset": "5",
                        "Retry-After": "5",
                    },
                ),
                json_response(200, {"success": True, "data": []}, {"RateLimit-Remaining": "7"}),
            ],
        )

        initial = mock.client.rate_limit
        assert initial is None

        mock.client.countries.countries()
        assert mock.client.rate_limit == RateLimit(limit=120, remaining=119, reset=42)

        with pytest.raises(RateLimitError):
            mock.client.document_email_batches.document_email_batches_create(7, email_batch())
        assert mock.client.rate_limit == RateLimit(limit=120, remaining=0, reset=5)

        mock.client.countries.countries()
        assert mock.client.rate_limit == RateLimit(limit=120, remaining=0, reset=5)

    def test_exposes_the_rate_limit_of_a_retried_read(self) -> None:
        mock = mock_client(
            [
                json_response(
                    429, failure("rate_limited", "rate_limit_exceeded"), {"Retry-After": "2"}
                ),
                json_response(
                    200,
                    {"success": True, "data": []},
                    {
                        "RateLimit-Limit": "120",
                        "RateLimit-Remaining": "119",
                        "RateLimit-Reset": "60",
                    },
                ),
            ],
        )

        mock.client.countries.countries()

        assert len(mock.requests) == 2
        assert mock.sleeps == [2.0]
        assert mock.client.rate_limit == RateLimit(limit=120, remaining=119, reset=60)
