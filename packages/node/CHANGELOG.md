# Changelog

All notable changes to this package are documented in this file. The format is based on
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and this package adheres to
[Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

## [0.1.0] - 2026-12-15

### Added

- Client for the fakturirane.bg API v2 generated from the OpenAPI document with openapi-generator
  7.26.0 (`typescript-fetch`).
- `createClient` / `FakturiraneClient` with personal-token Bearer authentication, a configurable base
  URL, a custom `fetch` and the response language.
- Automatic `operationKey` for document create, update and batch writes, and `newOperationKey()`.
- Bounded retries on `429` and `503` that honor `Retry-After`, only for reads and for writes that carry
  operation keys (3 attempts, 1 s without `Retry-After`, 30 s of waits per call), shared with the PHP
  and Python SDKs.
- A request timeout of 120 s per attempt (`timeoutMs`).
- `FakturiraneApiError` with `kind`, `errorCode`, field `errors`, `traceReference`, HTTP status and
  `retryAfter`.
- `client.rateLimit` with the latest `RateLimit-*` headers.
- ESM and CommonJS builds with type declarations; Node.js 18 or newer.

[Unreleased]: https://github.com/KrestonBulmar/fakturirane-bg-sdk/compare/node-v0.1.0...HEAD
[0.1.0]: https://github.com/KrestonBulmar/fakturirane-bg-sdk/releases/tag/node-v0.1.0
