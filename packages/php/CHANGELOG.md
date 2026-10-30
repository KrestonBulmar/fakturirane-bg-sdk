# Changelog

All notable changes to the PHP SDK (`krestonbulmar/fakturirane-bg`) are documented here.
The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and the package
uses [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

## [0.1.0] - Unreleased draft

### Added

- Generated client for the fakturirane.bg API v2 (openapi-generator 7.26.0, `php-nextgen`) under
  `KrestonBulmar\FakturiraneBg\Generated`.
- `FakturiraneClient` facade: personal token (Bearer) authentication, configurable base URL and
  `Accept-Language`, and accessors for every API group.
- `createDocument()`, `updateDocument()` and `createDocumentBatch()` generate a UUID v4
  `operationKey` when the caller omits one.
- Bounded retries of 429 and 503 responses that honor `Retry-After`, only for reads (`GET`, `HEAD`)
  and for writes that carry operation keys (`RetryPolicy`: 3 attempts, 1 s without `Retry-After`,
  30 s of waits per call), shared with the Node.js and Python SDKs.
- Typed exceptions with `kind`, `errorCode`, field `errors`, `traceReference`, HTTP status and
  `retryAfter`; `TransportException` when no response arrives.
- `lastRateLimit()` with the latest complete set of `RateLimit-*` headers.
- Default timeouts of 10 s to connect and 120 s per request, overridable through `httpOptions`.
