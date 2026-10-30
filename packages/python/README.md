# fakturirane-bg

Python client for the [fakturirane.bg](https://fakturirane.bg) API v2 (personal tokens).

- Typed API classes and pydantic v2 models generated from the official OpenAPI document.
- Bearer authentication with a personal token (`pt_…`).
- Automatic `operationKey` for document create, update and batch writes.
- Safe retries on `429` and `503` that honor `Retry-After`.
- Typed failures (`FakturiraneApiError`, `RateLimitError`) and the latest rate-limit headers.

> This package is developed in [KrestonBulmar/fakturirane-bg-sdk](https://github.com/KrestonBulmar/fakturirane-bg-sdk)
> (`packages/python/`). Please open issues and pull requests there.

## Requirements and installation

Python 3.11 or later. HTTP goes through urllib3 2; models use pydantic 2.

```sh
pip install fakturirane-bg
```

The distribution is `fakturirane-bg`; the import package is `fakturirane_bg`.

## Quick start

Create a personal token (`pt_…`) in your fakturirane.bg profile. A token acts as its owner within the
companies, offices and document actions it was granted.

```python
import os

from fakturirane_bg import create_client

client = create_client(os.environ["FAKTURIRANE_TOKEN"])

staging = create_client(
    os.environ["FAKTURIRANE_TOKEN"],
    base_url="https://staging.example.test",
    language="en",
)
```

Options: `base_url` (default `https://fakturirane.bg`, without `/api/v2`), `language` (`"bg"` or
`"en"`; the API answers in Bulgarian by default), `retry` and `sleep` (see
[Idempotency and retries](#idempotency-and-retries)), `connect_timeout`, `timeout` and `pool_manager`
(a `urllib3.PoolManager`, for example a `urllib3.ProxyManager` or custom TLS settings). The client is
also a context manager; `close()` releases its pooled connections.

Requests wait at most 10 s for a connection (`connect_timeout`) and 120 s for the response data
(`timeout`, applied as urllib3's read timeout to every request attempt, also with a custom
`pool_manager`); a timeout surfaces as a urllib3 exception like other network failures:

```python
patient = create_client(os.environ["FAKTURIRANE_TOKEN"], connect_timeout=5, timeout=300)
```

The client exposes one generated API object per tag: `companies`, `contractors`, `countries`,
`currencies`, `document_email_batches`, `documents`, `goods`, `owned`, `reports` and `units`. Methods
and parameters follow the operations of the [API reference](https://fakturirane.bg/api/v2/docs) in
snake_case (`documents_index`, `company_id`). Each method also has a `…_with_http_info` variant that
returns status, headers and data, and a `…_without_preload_content` variant that returns the raw
urllib3 response without decoding or error mapping. Use `client.documents.documents_reference_data()`
to look up the offices, banks, VAT rates, reasons and payment types a document can refer to.

### List companies

```python
companies = client.companies.companies(limit=20, offset=0)

for company in companies.data:
    print(company.id, company.name, company.bulstat)
```

### List documents with filters and paging

```python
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
```

### Create a document

Document writes accept the generated models (`fakturirane_bg.generated.models`) or plain mappings
with the API's JSON field names, as in the API reference. Set every required field; nullable required
fields are set to `None` explicitly.

```python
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
```

```python
saved = client.documents.document_editor_store(company_id, document)

print(saved.data.id)
```

An update names the revision it was based on; a newer revision on the server is a `conflict`:

```python
client.documents.document_editor_update(
    company_id,
    document_id,
    {**document, "expectedRevision": 1},
)
```

### Create a batch of documents and email them

```python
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
```

A batch is refused as a whole only before any write. After that each document reports its own
status: `created` and `replayed` documents are saved, `failed` ones were refused for a reason of their
own, and `unknown` or `not_processed` ones were left by an infrastructure failure. Repeat the batch
with the same operation keys (`item.operation_key`) to finish it: saved documents and logged emails are
not repeated.

### Download an export

`document_export` returns the file content as `bytes` (`pdf`, `html`, `xls` or `xlsx`):

```python
from pathlib import Path

pdf = client.documents.document_export(company_id, document_id, "pdf")

Path("invoice.pdf").write_bytes(pdf)
```

## Idempotency and retries

Document create, update and batch writes are idempotent per `operationKey`: repeating a write with the
same key returns what the API already saved, and a different body under the same key is a `conflict`.

`document_editor_store`, `document_editor_update` and `documents_batch` (and their variants) fill every
missing `operationKey` with a new UUID v4 and keep every key you pass. They never change your objects:
the key is added to the copy that is sent. To be able to repeat a write yourself later (for example
after a network failure or a process restart), create the key and keep it:

```python
import urllib3

from fakturirane_bg import new_operation_key

request = {**document, "operationKey": new_operation_key()}

try:
    client.documents.document_editor_store(company_id, request)
except urllib3.exceptions.HTTPError:
    # No response: the document may or may not be saved. Sending the same request with the
    # same operation key again returns the saved document instead of saving it twice.
    client.documents.document_editor_store(company_id, request)
```

On `429` and `503` the client waits for `Retry-After` (seconds or an HTTP date; `default_delay`, 1 s,
when it is absent) and repeats the request, but only when repeating it is safe:

- reads (`GET`, `HEAD`);
- writes whose body carries an operation key for everything they save (document create and update,
  and batches where every document has one).

Other writes, such as `document_email_batches_create`, are never repeated automatically. Retries are
bounded:

```python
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
```

A wait that would take the summed waits of one call beyond `max_total_delay` is not taken; the
failure is raised with its `retry_after`. Pass `sleep` to replace the waiting function (for example in tests).

## Rate limits

Limits apply per account, and separately to bulk operations (batches and document email batches).
`client.rate_limit` holds the `RateLimit-Limit`, `RateLimit-Remaining` and `RateLimit-Reset` headers of
the latest response that carried all three, retried attempts included; a response without them keeps
the previous value:

```python
client.countries.countries()

rate_limit = client.rate_limit  # None until a response carried RateLimit-* headers

if rate_limit is not None:
    print(rate_limit.limit, rate_limit.remaining, rate_limit.reset)
```

`reset` is the number of seconds until the current window resets. A refused request (`429`) carries
`Retry-After`, which the retry policy above honors.

## Handle errors

Every non-2xx response is raised as a `FakturiraneApiError`; a rate limit (`kind == "rate_limited"`)
is its subclass `RateLimitError`:

```python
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
```

| Attribute         | Meaning                                                                                                                                |
| ----------------- | -------------------------------------------------------------------------------------------------------------------------------------- |
| `status`          | HTTP status.                                                                                                                           |
| `kind`            | `malformed_request`, `validation`, `unauthenticated`, `not_found`, `forbidden`, `conflict`, `rate_limited`, `unavailable`, `internal`. |
| `error_code`      | Stable machine-readable code; `http_<status>` when the response carried no failure body (for example a proxy error).                   |
| `errors`          | Field violations (`FieldError` with `field`, `message`, `code`) for `validation`.                                                      |
| `details`         | Extra failure details.                                                                                                                 |
| `trace_reference` | Quote it when asking for help.                                                                                                         |
| `retry_after`     | Seconds to wait, when the API said so.                                                                                                 |
| `message`         | The API's safe message (also `str(error)`).                                                                                            |
| `response`        | The raw response; its body has already been read.                                                                                      |

When the failure body has no `kind`, it follows from the HTTP status. Network failures (no response)
are not mapped: they surface as urllib3 exceptions (`urllib3.exceptions.HTTPError`), after urllib3's own
connection retries.

## API reference

The full API reference is at <https://fakturirane.bg/api/v2/docs>. The generated layer has no separate
docs folder; its API classes and models in `fakturirane_bg.generated` carry docstrings and type hints.

## Versioning

The package follows [Semantic Versioning](https://semver.org/) independently of the API. Every release
targets API version 2 (`/api/v2`); additive API changes arrive in minor releases, and a new major API
version will be a new major package version. 0.x releases may still change the handwritten layer
between minor versions. Pre-releases are published with PEP 440 versions (`0.2.0-rc.1` is published as
`0.2.0rc1`). See [CHANGELOG.md](https://github.com/KrestonBulmar/fakturirane-bg-sdk/blob/main/packages/python/CHANGELOG.md).

## Development

The package uses a plain virtual environment and pip with the pinned `requirements-dev.txt`:

```sh
python3 -m venv .venv
.venv/bin/python -m pip install -r requirements-dev.txt
.venv/bin/python -m pip install --no-deps -e .
.venv/bin/python -m pytest          # tests (mocked HTTP)
.venv/bin/mypy                      # strict type checking of src, tests and examples
.venv/bin/ruff check . && .venv/bin/ruff format --check .
.venv/bin/python -m build           # sdist and wheel in dist/
scripts/generate.sh                 # regenerate src/fakturirane_bg/generated (Docker)
scripts/generate.sh --check         # fail when the generated layer differs from the spec
```

`scripts/generate.sh` runs the openapi-generator image pinned in `../../spec/generator-image.txt` with
`openapi-generator.yaml` (generator `python`, pydantic v2) and copies only the generated
`fakturirane_bg/generated` package. Never edit `src/fakturirane_bg/generated` by hand; change the spec or
the generator configuration and regenerate. Every Python example of this README is type-checked from
`examples/usage.py`; `tests/test_readme.py` keeps the two in step.

## License

[MIT](https://github.com/KrestonBulmar/fakturirane-bg-sdk/blob/main/packages/python/LICENSE)
