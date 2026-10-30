# @krestonbulmar/fakturirane-bg

Node.js and TypeScript client for the [fakturirane.bg](https://fakturirane.bg) API v2 (personal tokens).

- Typed API classes and models generated from the official OpenAPI document.
- Bearer authentication with a personal token (`pt_…`).
- Automatic `operationKey` for document create, update and batch writes.
- Safe retries on `429` and `503` that honor `Retry-After`.
- Typed failures (`FakturiraneApiError`) and the latest rate-limit headers.

> This package is developed in [KrestonBulmar/fakturirane-bg-sdk](https://github.com/KrestonBulmar/fakturirane-bg-sdk)
> (`packages/node/`). Please open issues and pull requests there.

## Requirements and installation

Node.js 18 or newer (the global `fetch`). The package ships ESM and CommonJS builds with type
declarations.

```sh
npm install @krestonbulmar/fakturirane-bg
```

## Quick start

Create a personal token (`pt_…`) in your fakturirane.bg profile. A token acts as its owner within the
companies, offices and document actions it was granted.

```ts
const client = createClient({ token: process.env.FAKTURIRANE_TOKEN ?? '' });

const staging = createClient({
    token: process.env.FAKTURIRANE_TOKEN ?? '',
    baseUrl: 'https://staging.example.test',
    language: 'en',
});
```

Options: `token`, `baseUrl` (default `https://fakturirane.bg`, without `/api/v2`), `fetch` (custom
implementation), `language` (`'bg'` or `'en'`; the API answers in Bulgarian by default), `timeoutMs`,
`retry` and `sleep` (see [Idempotency and retries](#idempotency-and-retries)).

Each request attempt is aborted after 120 s (`timeoutMs`); the error is a `FetchError` whose `cause`
is a `TimeoutError`. Connecting is limited by the fetch implementation: the built-in Node.js fetch gives
up after 10 s. To change the connect timeout, pass a `fetch` that uses your own undici dispatcher.

```ts
const patient = createClient({
    token: process.env.FAKTURIRANE_TOKEN ?? '',
    timeoutMs: 300_000,
});
```

The client exposes one generated API class per tag: `companies`, `contractors`, `countries`,
`currencies`, `documentEmailBatches`, `documents`, `goods`, `owned`, `reports` and `units`. Every method
takes a single request object; `…Raw` variants also return the raw `Response`. Response properties are
camelCase (`trace_reference` becomes `traceReference`). Use `client.documents.documentsReferenceData()`
to look up the offices, banks, VAT rates, reasons and payment types a document can refer to. The
examples below use a `client`, a `companyId` and a `documentId`.

### List companies

```ts
const companies = await client.companies.companies({
    limit: 20,
    offset: 0,
});

for (const company of companies.data) {
    console.log(company.id, company.name, company.bulstat);
}
```

### List documents with filters and paging

```ts
const page = await client.documents.documentsIndex({
    companyId,
    direction: 'out',
    status: 'unpaid',
    dateFrom: '2026-01-01',
    order: '-invoice_date',
    limit: 50,
    offset: 0,
});

console.log(page.count);

for (const row of page.data) {
    console.log(
        row.id,
        row.invoiceNumber,
        row.counterpartyName,
        row.storedTotal,
    );
}
```

### Create a document

Set every required field of the input; nullable required fields are set to `null` explicitly. Business
dates are `YYYY-MM-DD` strings.

```ts
const party = {
    name: null,
    officeName: null,
    city: null,
    address: null,
    mol: null,
};

const input: DocumentSaveInputDto = {
    header: {
        type: 1, // invoice
        invoiceDate: '2026-10-30',
        supplierOfficeId: 10,
        recipientCompanyId: 20,
        recipientOfficeId: 30,
        attendDate: null,
        attendTo: null,
        paidDate: null,
        payment: { type: 2, bankId: null },
        notes: null,
        dealLocation: null,
        vatReasonId: null,
        noVatReasonId: null,
        relatedDocumentId: null,
    },
    supplierDisplay: party, // null values keep the saved names and addresses
    recipientDisplay: party,
    lineMetadata: [
        {
            key: 'line_1',
            title: 'Consulting services',
            type: 1,
            unitId: 1,
            catalogGoodId: null,
        },
    ],
    financial: {
        currency: 'EUR',
        vatPercent: '20',
        lines: [{ key: 'line_1', quantity: '1', unitPrice: '100.00' }],
    },
};
```

```ts
const saved = await client.documents.documentEditorStore({
    companyId,
    documentEditorSaveRequestDto: { expectedRevision: null, input },
});

console.log(saved.data.id);
```

An update names the revision it was based on; a newer revision on the server is a `conflict`:

```ts
await client.documents.documentEditorUpdate({
    companyId,
    id: documentId,
    documentEditorSaveRequestDto: { expectedRevision: 1, input },
});
```

### Create a batch of documents and email them

`first` and `second` are document save bodies (`{ expectedRevision: null, input }`):

```ts
const batch = await client.documents.documentsBatch({
    companyId,
    createDocumentBatchDto: {
        documents: [
            { document: first, email: 'billing@client-a.example' },
            { document: second, email: null }, // the counterparty's address
        ],
        send: { types: ['original'] },
    },
});

for (const item of batch.data.documents) {
    // created | replayed | failed | unknown | not_processed
    console.log(item.index, item.status, item.number, item.operationKey);

    if (item.status === 'failed' && item.error !== null) {
        console.log(item.error.errorCode, item.error.error);
    }

    if (item.delivery !== null) {
        console.log(item.delivery.status);
    }
}
```

A batch is refused as a whole only before any write. After that each document reports its own
status: `created` and `replayed` documents are saved, `failed` ones were refused for a reason of their
own, and `unknown` or `not_processed` ones were left by an infrastructure failure. Repeat the same batch
with the same operation keys (`item.operationKey`) to finish it: saved documents and logged emails are
not repeated.

### Download an export

`documentExport` returns the file as a `Blob` (`pdf`, `html`, `xls` or `xlsx`):

```ts
const pdf = await client.documents.documentExport({
    companyId,
    id: documentId,
    format: 'pdf',
});

await writeFile('invoice.pdf', Buffer.from(await pdf.arrayBuffer()));
```

## Idempotency and retries

Document create, update and batch writes are idempotent per `operationKey`: repeating a write with the
same key returns what the API already saved, and a different body under the same key is a `conflict`.

`documentEditorStore`, `documentEditorUpdate` and `documentsBatch` (and their `…Raw` variants) fill
every missing `operationKey` with a new UUID and never change one you pass; your objects are not
modified. To be able to repeat a write yourself later (for example after a network failure or a
process restart), create the key and keep it:

```ts
const request = {
    companyId,
    documentEditorSaveRequestDto: {
        operationKey: newOperationKey(),
        expectedRevision: null,
        input,
    },
};

try {
    await client.documents.documentEditorStore(request);
} catch (error) {
    if (error instanceof FakturiraneApiError) {
        throw error;
    }

    // No response: the document may or may not be saved. Sending the same request with the
    // same operation key again returns the saved document instead of saving it twice.
    await client.documents.documentEditorStore(request);
}
```

On `429` and `503` the client waits for `Retry-After` (seconds or an HTTP date; `defaultDelayMs`, 1 s,
when it is absent) and repeats the request, but only when repeating it is safe:

- reads (`GET`, `HEAD`);
- writes whose body carries an operation key for everything they save (document create and update,
  and batches where every document has one).

Other writes, such as `documentEmailBatchesCreate`, are never repeated automatically. Retries are
bounded:

```ts
const client = createClient({
    token,
    retry: {
        maxAttempts: 3, // total attempts, including the first
        maxTotalDelayMs: 30_000, // summed waits of one call
        defaultDelayMs: 1_000, // wait when Retry-After is absent
    },
});

const noRetries = createClient({ token, retry: false });
```

A wait that would take the summed waits of one call beyond `maxTotalDelayMs` is not taken; the error is
thrown with its `retryAfter`.
Pass `sleep` to replace the waiting function (for example in tests).

## Rate limits

Limits apply per account, and separately to bulk operations (batches and document email batches).
`client.rateLimit` holds the `RateLimit-Limit`, `RateLimit-Remaining` and `RateLimit-Reset` headers of
the latest response that carried all three, retried attempts included; a response without them keeps
the previous value:

```ts
await client.countries.countries();

const rateLimit = client.rateLimit; // undefined until a response carried RateLimit-* headers

if (rateLimit !== undefined) {
    console.log(rateLimit.limit, rateLimit.remaining, rateLimit.reset);
}
```

`reset` is the number of seconds until the current window resets. A refused request (`429`) carries
`Retry-After`, which the retry options above honor.

## Handle errors

Every non-2xx response is thrown as a `FakturiraneApiError`:

```ts
try {
    await client.documents.documentEditorStore({
        companyId,
        documentEditorSaveRequestDto: { expectedRevision: null, input },
    });
} catch (error) {
    if (!(error instanceof FakturiraneApiError)) {
        throw error;
    }

    switch (error.kind) {
        case 'validation':
            for (const violation of error.errors) {
                console.error(
                    violation.field,
                    violation.message,
                    violation.code,
                );
            }
            break;
        case 'conflict':
            // The operation key was used with a different body, or a newer revision exists.
            break;
        case 'rate_limited':
            // Retries were exhausted, or the wait was longer than the retry options allow.
            console.error(`Retry after ${error.retryAfter} s`);
            break;
        default:
            console.error(error.status, error.errorCode, error.message);
    }

    console.error('Quote this when asking for help:', error.traceReference);
}
```

| Property         | Meaning                                                                                                                                |
| ---------------- | -------------------------------------------------------------------------------------------------------------------------------------- |
| `status`         | HTTP status.                                                                                                                           |
| `kind`           | `malformed_request`, `validation`, `unauthenticated`, `not_found`, `forbidden`, `conflict`, `rate_limited`, `unavailable`, `internal`. |
| `errorCode`      | Stable machine-readable code; `http_<status>` when the response carried no failure body (for example a proxy error).                   |
| `errors`         | Field violations (`field`, `message`, `code`) for `validation`.                                                                        |
| `details`        | Extra failure details.                                                                                                                 |
| `traceReference` | Quote it when asking for help.                                                                                                         |
| `retryAfter`     | Seconds to wait, when the API said so.                                                                                                 |
| `message`        | The API's safe message.                                                                                                                |
| `response`       | The raw `Response`; its body has already been read.                                                                                    |

When the failure body has no `kind`, it follows from the HTTP status. Network failures are not mapped:
they surface as the generated `FetchError`.

## API reference

The full API reference is at <https://fakturirane.bg/api/v2/docs>. The generated layer has no separate
docs folder; its API classes and models carry TSDoc comments and type declarations.

## Versioning

The package follows [Semantic Versioning](https://semver.org/) independently of the API. Every release
targets API version 2 (`/api/v2`); additive API changes arrive in minor releases, and a new major API
version will be a new major package version. 0.x releases may still change the handwritten layer
between minor versions. See [CHANGELOG.md](CHANGELOG.md).

## Development

```sh
pnpm install
pnpm generate        # regenerate src/generated (Docker, digest-pinned openapi-generator)
pnpm generate:check  # fail when src/generated differs from the spec
pnpm typecheck && pnpm lint && pnpm format:check && pnpm test && pnpm build
```

The generated layer (`src/generated`) is never edited by hand. Every TypeScript example of this README
is type-checked from `examples/usage.ts`; `test/readme.test.ts` keeps the two in step.

## License

[MIT](LICENSE)
