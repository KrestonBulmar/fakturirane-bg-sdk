# Agent & Developer Guide

Rules for AI agents and developers working in the fakturirane.bg SDK monorepo. Package-specific details live in
[`packages/php/README.md`](packages/php/README.md), [`packages/node/README.md`](packages/node/README.md) and
[`packages/python/README.md`](packages/python/README.md); this file holds the rules shared by all of them.
Contribution rules for outside contributors are in [`CONTRIBUTING.md`](CONTRIBUTING.md).

## Repository layout

| Path               | Contents                                                                                                  |
| ------------------ | --------------------------------------------------------------------------------------------------------- |
| `spec/`            | Pinned OpenAPI 3.1 document (`v2.json`), its provenance (`v2.source.json`) and the generator image        |
| `packages/php/`    | Composer package `krestonbulmar/fakturirane-bg`, mirrored read-only to `KrestonBulmar/fakturirane-bg-php` |
| `packages/node/`   | npm package `@krestonbulmar/fakturirane-bg`                                                               |
| `packages/python/` | PyPI distribution `fakturirane-bg` (import package `fakturirane_bg`)                                      |
| `scripts/`         | Root tooling: spec fetch and verification, generation for all packages, changelog reading, license check  |
| `docs/`            | Owner documentation, including [`docs/RELEASING.md`](docs/RELEASING.md)                                   |

Each package is self-contained: its own dependencies, lockfile, tests, README, CHANGELOG and LICENSE. The root
holds only shared rules and development tooling (commitlint, husky, lint-staged, Prettier) and never package
dependencies. `packages/node/` keeps its own `pnpm-workspace.yaml` so it stays an independent pnpm root; do not
remove it, or the root `pnpm-workspace.yaml` would capture its installs.

Every directory in `packages/` is one SDK; root scripts and the spec-drift workflow discover them. Adding an SDK
means adding `packages/<sdk>/` with an executable `scripts/generate.sh`, a `LICENSE` identical to the root one
(`scripts/check-licenses.sh`), its own README, CHANGELOG, CI and release workflow, and a commitlint scope.

Each package README is the page shown on its registry (Packagist, npm, PyPI) and is written for SDK users. Its
code examples live in a type-checked examples file (`examples/usage.php`, `examples/usage.ts`,
`examples/usage.py`), and a test in each package fails when a README code block is not contained in that file.
Change both together.

Behaviour shared by the SDKs is defined once in [Shared client behavior](#shared-client-behavior).

## Shared client behavior

Every SDK implements this policy. A change to it is made in every SDK, with the same test cases, or the pull
request explains why it does not apply.

| Aspect            | Policy                                                                                                                                                                                                                                                           |
| ----------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Operation keys    | Document create, update and batch writes fill every missing `operationKey` with a UUID v4 and never change one the caller passed.                                                                                                                                |
| Retried responses | `429` and `503` only.                                                                                                                                                                                                                                            |
| Retried requests  | `GET` and `HEAD`; any other method only when its JSON body carries a non-empty top-level `operationKey`, or a non-empty `documents` list whose every item has a non-empty `document.operationKey`. Everything else (for example email batches) is never retried. |
| Attempts          | At most 3 in total, the first included (configurable; retries can be disabled).                                                                                                                                                                                  |
| Wait              | The `Retry-After` header (delay seconds or an HTTP date); without it a constant 1 s. The body's `retry_after` is exposed on the failure, not used for waiting.                                                                                                   |
| Waiting budget    | 30 s of summed waits per call. When the next wait would exceed what is left, the client stops and raises the failure with its `retryAfter`.                                                                                                                      |
| Rate limit        | Exposed only when `RateLimit-Limit`, `RateLimit-Remaining` and `RateLimit-Reset` are all present as whole numbers, read from every attempt; a response without all three keeps the latest complete value. Empty until the first complete set.                    |
| Timeouts          | 10 s to connect and 120 s per request, overridable through the client options (PHP `httpOptions`, Node.js `timeoutMs`, Python `connect_timeout`/`timeout`). Each README states how its HTTP stack applies them.                                                  |
| Failures          | Typed failure with HTTP status, `kind`, error code, field errors, trace reference, details and retry-after (header first, then the body's `retry_after`); `kind` falls back to the HTTP status when the body has none.                                           |

The client tests of each SDK (`packages/php/tests/FakturiraneClientTest.php`, `packages/node/test/client.test.ts`,
`packages/python/tests/test_client.py`) cover this policy with the same cases and expectations.

## Language, commits and pull requests

- Pull request titles and descriptions, commit messages, code, comments and package documentation are written in
  English. Owner-facing guides in `docs/` may be written in Bulgarian.
- Commits follow Conventional Commits with one of the scopes `php`, `node`, `python`, `spec`, `ci` or `repo`
  (`commitlint.config.cjs`). A change to one package uses that package's scope.
- Do not add `Co-Authored-By` trailers, "Generated with" lines or any other AI attribution to commits, pull
  request titles or pull request descriptions.
- Agents never merge pull requests or branches, never enable auto-merge, never push release tags and never
  publish packages. Transfer changes through a pull request and leave merging and releasing to the owner.

## Generated and handwritten code

Each package has two layers:

- **Generated layer** (`packages/php/src/Generated/`, `packages/node/src/generated/`,
  `packages/python/src/fakturirane_bg/generated/`): produced by openapi-generator from
  `spec/v2.json` with the digest-pinned image in `spec/generator-image.txt`. It is **never edited by hand**, not
  even for formatting. Formatters and linters exclude it.
- **Handwritten facade**: a thin, documented API that wraps the generated layer. All public behaviour,
  ergonomics and fixes belong here or in the generator configuration (`packages/<sdk>/openapi-generator.yaml`,
  `packages/<sdk>/.openapi-generator-ignore`).

To change generated code, change the spec, the generator configuration or the image, then regenerate:

```sh
scripts/generate.sh           # regenerate every package in packages/
scripts/generate.sh --check   # fail if committed generated code differs from a fresh generation
```

Each package provides an executable `packages/<sdk>/scripts/generate.sh` that reads `../../spec/v2.json`, uses the
image in `../../spec/generator-image.txt` and accepts `--check`. Generation needs Docker.

## Spec update flow

1. Choose the ref of the main repository (`KrestonBulmar/fakturirane.bg`) to take `apps/resources/openapi/v2.json` from. Stable
   SDK releases require an approved API release tag; any other ref only allows pre-release versions.
2. Run `scripts/fetch-spec.sh <git-ref>` (main repository clone in `FAKTURIRANE_REPO`, default `../fakturirane.bg`).
   It writes `spec/v2.json` and rewrites `spec/v2.source.json` (commit, tag, SHA-256). Never edit either file by hand.
3. Run `scripts/generate.sh`, review the generated diff and adapt the handwritten facades, tests and changelogs.
4. Commit the spec update with scope `spec` and each package adaptation with its own scope.

`scripts/verify-spec.sh` checks the recorded digest; CI and the release workflows run it.

## Versioning and releases

- Each package is versioned independently with SemVer and released by a tag: `php-vX.Y.Z`, `node-vX.Y.Z` or
  `python-vX.Y.Z` (pre-releases: `php-v0.2.0-beta.1`, `node-v0.2.0-rc.1`, `python-v0.2.0-rc.1`; Python
  pre-releases are limited to `-alpha.N`, `-beta.N` and `-rc.N`, which PyPI shows in PEP 440 form).
- The newest entry of the package `CHANGELOG.md` (Keep a Changelog format, `## [X.Y.Z] - YYYY-MM-DD`) must equal
  the tag version. For Node, `packages/node/package.json` `version` must also equal it; for Python,
  `packages/python/pyproject.toml` `project.version`. PHP has no `version` field in
  `composer.json`; Composer takes versions from the mirrored tag.
- A stable version (no pre-release suffix) is released only when `spec/v2.source.json` has a non-null
  `apiReleaseTag`.
- The owner performs releases; the procedure is in [`docs/RELEASING.md`](docs/RELEASING.md).

## Checks before a pull request

Run the checks of every package your change touches, plus the root checks.

Root:

```sh
pnpm install
pnpm run format:check
scripts/verify-spec.sh
scripts/check-licenses.sh
bash -n scripts/*.sh
```

PHP (`packages/php/`, after `composer install`):

```sh
composer validate --strict
scripts/generate.sh --check
composer test
composer analyse
composer cs:check
```

Node (`packages/node/`, after `pnpm install --frozen-lockfile`):

```sh
pnpm run generate:check
pnpm run format:check
pnpm run lint
pnpm run typecheck
pnpm run test
pnpm run build
```

Python (`packages/python/`, after `python3 -m venv .venv`, `.venv/bin/python -m pip install -r requirements-dev.txt`
and `.venv/bin/python -m pip install --no-deps -e .`):

```sh
scripts/generate.sh --check
.venv/bin/ruff check .
.venv/bin/ruff format --check .
.venv/bin/mypy
.venv/bin/python -m pytest
.venv/bin/python -m build
```

## Dependencies and tooling

- Use pnpm (version from `packageManager`) for the root and `packages/node/`, Composer for `packages/php/`, and a
  plain virtual environment with pip for `packages/python/` (uv is not required; `requirements-dev.txt` is the
  pinned lock of the development environment, including transitive dependencies).
- `packages/python/` supports Python 3.11 or later. Change the minimum in one step: `requires-python` and the
  classifiers in `pyproject.toml`, the ruff and mypy targets, the CI matrix in `.github/workflows/ci-python.yml`,
  `requirements-dev.txt` (resolved with `--python-version` set to the minimum) and the READMEs.
- Pin exact versions for development tools and keep lockfiles committed. Only resolve versions published at least
  as long ago as the `minimumReleaseAge` in the relevant `pnpm-workspace.yaml`; for Python the same two weeks as
  `packages/node/` (`pip install --uploaded-prior-to <date>` resolves such a set).
- Pin the first-party `actions/*` actions already in use to released major versions; pin every other action
  (and every newly added one) to a full commit SHA with the version in a comment.
- Format before handing code over for review: Prettier for root and `packages/node/` files, the PHP package's
  fixer for `packages/php/`, ruff for `packages/python/`. The pre-commit hook runs all three on staged files.
- Never store credentials, tokens or `.env` values in the repository.
