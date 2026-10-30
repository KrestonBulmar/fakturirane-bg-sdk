"""The README examples, type-checked by mypy and kept in step by tests/test_readme.py.

Every Python block of README.md must appear here verbatim (indentation aside). The functions are
not run against the API.
"""

from __future__ import annotations

from typing import Any

from fakturirane_bg import FakturiraneClient


def create_clients() -> None:
    import os

    from fakturirane_bg import create_client

    client = create_client(os.environ["FAKTURIRANE_TOKEN"])

    staging = create_client(
        os.environ["FAKTURIRANE_TOKEN"],
        base_url="https://staging.example.test",
        language="en",
    )

    patient = create_client(os.environ["FAKTURIRANE_TOKEN"], connect_timeout=5, timeout=300)

    print(client, staging, patient)


def list_companies(client: FakturiraneClient) -> None:
    companies = client.companies.companies(limit=20, offset=0)

    for company in companies.data:
        print(company.id, company.name, company.bulstat)


def list_documents(client: FakturiraneClient, company_id: int) -> None:
    from datetime import date

    page = client.documents.documents_index(
        company_id,
        direction="out",
        status="unpaid",
        date_from=date(2026, 1, 1),
        order="-invoice_date",
        limit=50,
        offset=0,
    )

    print(page.count)

    for row in page.data:
        print(row.id, row.invoice_number, row.counterparty_name, row.stored_total)


def build_document() -> dict[str, Any]:
    party = {"name": None, "officeName": None, "city": None, "address": None, "mol": None}

    document = {
        "expectedRevision": None,  # None for a new document
        "input": {
            "header": {
                "type": 1,  # invoice
                "invoiceDate": "2026-10-30",
                "supplierOfficeId": 10,
                "recipientCompanyId": 20,
                "recipientOfficeId": 30,
                "attendDate": None,
                "attendTo": None,
                "paidDate": None,
                "payment": {"type": 2, "bankId": None},
                "notes": None,
                "dealLocation": None,
                "vatReasonId": None,
                "noVatReasonId": None,
                "relatedDocumentId": None,
            },
            "supplierDisplay": party,  # None values keep the saved names and addresses
            "recipientDisplay": party,
            "lineMetadata": [
                {
                    "key": "line_1",
                    "title": "Consulting services",
                    "type": 1,
                    "unitId": 1,
                    "catalogGoodId": None,
                },
            ],
            "financial": {
                "currency": "EUR",
                "vatPercent": "20",
                "lines": [{"key": "line_1", "quantity": "1", "unitPrice": "100.00"}],
            },
        },
    }

    return document  # noqa: RET504 - the README shows the assignment


def create_document(client: FakturiraneClient, company_id: int, document: dict[str, Any]) -> None:
    saved = client.documents.document_editor_store(company_id, document)

    print(saved.data.id)


def update_document(
    client: FakturiraneClient,
    company_id: int,
    document_id: int,
    document: dict[str, Any],
) -> None:
    client.documents.document_editor_update(
        company_id,
        document_id,
        {**document, "expectedRevision": 1},
    )


def create_batch(
    client: FakturiraneClient,
    company_id: int,
    first: dict[str, Any],
    second: dict[str, Any],
) -> None:
    batch = {
        "documents": [
            {"document": first, "email": "billing@client-a.example"},
            {"document": second, "email": None},  # the counterparty's address
        ],
        "send": {"types": ["original"]},
    }

    result = client.documents.documents_batch(company_id, batch)

    for item in result.data.documents:
        # created | replayed | failed | unknown | not_processed
        print(item.index, item.status, item.number, item.operation_key)

        if item.status == "failed" and item.error is not None:
            print(item.error.error_code, item.error.error)

        if item.delivery is not None:
            print(item.delivery.status)


def download_export(client: FakturiraneClient, company_id: int, document_id: int) -> None:
    from pathlib import Path

    pdf = client.documents.document_export(company_id, document_id, "pdf")

    Path("invoice.pdf").write_bytes(pdf)


def keep_operation_key(
    client: FakturiraneClient, company_id: int, document: dict[str, Any]
) -> None:
    import urllib3

    from fakturirane_bg import new_operation_key

    request = {**document, "operationKey": new_operation_key()}

    try:
        client.documents.document_editor_store(company_id, request)
    except urllib3.exceptions.HTTPError:
        # No response: the document may or may not be saved. Sending the same request with the
        # same operation key again returns the saved document instead of saving it twice.
        client.documents.document_editor_store(company_id, request)


def configure_retries() -> None:
    from fakturirane_bg import RetryPolicy, create_client

    client = create_client(
        "pt_…",
        retry=RetryPolicy(
            max_attempts=3,  # total attempts, including the first
            max_total_delay=30.0,  # summed waits of one call, in seconds
            default_delay=1.0,  # wait when Retry-After is absent, in seconds
        ),
    )

    no_retries = create_client("pt_…", retry=False)

    print(client, no_retries)


def read_rate_limit(client: FakturiraneClient) -> None:
    client.countries.countries()

    rate_limit = client.rate_limit  # None until a response carried RateLimit-* headers

    if rate_limit is not None:
        print(rate_limit.limit, rate_limit.remaining, rate_limit.reset)


def handle_errors(client: FakturiraneClient, company_id: int, document: dict[str, Any]) -> None:
    from fakturirane_bg import FakturiraneApiError, RateLimitError

    try:
        client.documents.document_editor_store(company_id, document)
    except RateLimitError as error:
        # Retries were exhausted, or the wait was longer than the retry policy allows.
        print(f"Retry after {error.retry_after} s")
    except FakturiraneApiError as error:
        if error.kind == "validation":
            for violation in error.errors:
                print(violation.field, violation.message, violation.code)
        elif error.kind == "conflict":
            pass  # the operation key was used with a different body, or a newer revision exists
        else:
            print(error.status, error.error_code, error.message)

        print("Quote this when asking for help:", error.trace_reference)
