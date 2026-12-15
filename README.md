<p align="center"><a href="https://fakturirane.bg"><img src="docs/assets/banner.png" alt="Fakturirane.bg, part of Kreston BulMar" width="820"></a></p>

# fakturirane.bg SDKs

Official client libraries for the [fakturirane.bg](https://fakturirane.bg) API v2, generated from one pinned
OpenAPI document and wrapped in small handwritten facades.

| SDK     | Registry                                                                                       | Source                                 | Documentation                                            |
| ------- | ---------------------------------------------------------------------------------------------- | -------------------------------------- | -------------------------------------------------------- |
| PHP     | [`krestonbulmar/fakturirane-bg`](https://packagist.org/packages/krestonbulmar/fakturirane-bg)  | [`packages/php/`](packages/php/)       | [`packages/php/README.md`](packages/php/README.md)       |
| Node.js | [`@krestonbulmar/fakturirane-bg`](https://www.npmjs.com/package/@krestonbulmar/fakturirane-bg) | [`packages/node/`](packages/node/)     | [`packages/node/README.md`](packages/node/README.md)     |
| Python  | [`fakturirane-bg`](https://pypi.org/project/fakturirane-bg/)                                   | [`packages/python/`](packages/python/) | [`packages/python/README.md`](packages/python/README.md) |

Installation, usage, retries, rate limits and error handling are described in each package README. The API
reference is at <https://fakturirane.bg/api/v2/docs>.

The PHP package is installed from a read-only mirror (`KrestonBulmar/fakturirane-bg-php`) that is updated only by
releases from this repository. Report issues and send pull requests here; see [CONTRIBUTING.md](CONTRIBUTING.md).

## Layout

```text
spec/
  v2.json              pinned copy of apps/resources/openapi/v2.json from the main API repository
  v2.source.json       its source commit, API release tag and SHA-256 digest
  generator-image.txt  digest-pinned openapi-generator image used by every SDK
packages/
  php/                 Composer package (own dependencies, tests, README, CHANGELOG, LICENSE)
  node/                npm package (own dependencies, tests, README, CHANGELOG, LICENSE)
  python/              PyPI package (own dependencies, tests, README, CHANGELOG, LICENSE)
scripts/               fetch-spec.sh, verify-spec.sh, generate.sh, changelog.sh, check-licenses.sh
docs/RELEASING.md      release and publishing guide for the owner
```

Every directory in `packages/` is one SDK. The root scripts discover them, so a new SDK only needs its own
folder with an executable `scripts/generate.sh` and a `LICENSE` identical to the root one.

## Development

Requirements: Node.js 22.22.1 or later with pnpm (see `packageManager`), PHP and Composer for `packages/php/`,
Python 3.11 or later for `packages/python/`, and Docker for code generation.

```sh
pnpm install            # root tooling and Git hooks (commitlint, lint-staged, Prettier)
pnpm run format:check
scripts/check-licenses.sh
```

Package dependencies are installed inside each package: `composer install` in `packages/php/`, `pnpm install` in
`packages/node/`, and a virtual environment in `packages/python/` (see its README).

## Updating the spec and regenerating

```sh
scripts/fetch-spec.sh <git-ref>   # copy apps/resources/openapi/v2.json at that ref of the main repository
scripts/generate.sh               # regenerate the generated layer of every SDK
scripts/generate.sh --check       # verify committed generated code matches the spec
```

`fetch-spec.sh` reads the main repository from `FAKTURIRANE_REPO` (default `../fakturirane.bg`) with `git show`, so
its working tree is never touched. The generated layers are never edited by hand; see [`AGENTS.md`](AGENTS.md).

## Releases

Packages are versioned independently and released by tags `php-vX.Y.Z`, `node-vX.Y.Z` and `python-vX.Y.Z`. See
[`docs/RELEASING.md`](docs/RELEASING.md).

## License

[MIT](LICENSE)
