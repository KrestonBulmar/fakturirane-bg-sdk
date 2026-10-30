# Changelog

All notable changes to the Python SDK (`fakturirane-bg`) are documented in this file. The format is
based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and this package adheres to
[Semantic Versioning](https://semver.org/spec/v2.0.0.html); pre-releases are published with their
PEP 440 form (`0.2.0-rc.1` as `0.2.0rc1`).

## [Unreleased]

## [0.1.0] - Unreleased

### Added

- Client for the fakturirane.bg API v2 generated from the OpenAPI document with openapi-generator
  7.26.0 (`python`, pydantic v2) under `fakturirane_bg.generated`.
- `create_client` / `FakturiraneClient` with personal-token Bearer authentication, a configurable base
  URL, the response language and a custom urllib3 pool manager.
- Automatic `operationKey` for document create, update and batch writes, and `new_operation_key()`.
- Bounded retries on `429` and `503` that honor `Retry-After`, only for reads and for writes that carry
  operation keys (`RetryPolicy`: 3 attempts, 1 s without `Retry-After`, 30 s of waits per call), shared
  with the PHP and Node.js SDKs.
- Default timeouts of 10 s to connect and 120 s to read the response (`connect_timeout`, `timeout`).
- `FakturiraneApiError` with `kind`, `error_code`, field `errors`, `details`, `trace_reference`, HTTP
  status and `retry_after`, and its subclass `RateLimitError`.
- `client.rate_limit` with the latest `RateLimit-*` headers.
- Python 3.11 or newer; type hints (`py.typed`).

[Unreleased]: https://github.com/KrestonBulmar/fakturirane-bg-sdk/compare/python-v0.1.0...HEAD
[0.1.0]: https://github.com/KrestonBulmar/fakturirane-bg-sdk/releases/tag/python-v0.1.0
