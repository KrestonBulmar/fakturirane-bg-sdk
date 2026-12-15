#!/usr/bin/env bash
# Copies apps/resources/openapi/v2.json at a Git ref of the main fakturirane.bg repository into spec/v2.json
# and rewrites spec/v2.source.json with the source commit, the API release tag and the SHA-256 digest.
#
# Usage: scripts/fetch-spec.sh <git-ref>
#   FAKTURIRANE_REPO  path to a local clone of the main repository (default: ../fakturirane.bg)
#
# The ref is read with `git show`, so the main repository's working tree is never touched.
# Fetch the ref first (for example `git -C ../fakturirane.bg fetch --tags origin`).
set -euo pipefail

usage() {
    echo "Usage: $0 <git-ref>" >&2
    exit 2
}

if [ "$#" -ne 1 ] || [ -z "$1" ]; then
    usage
fi

ref="$1"
root="$(cd "$(dirname "$0")/.." && pwd)"
source_path="apps/resources/openapi/v2.json"
source_repository="KrestonBulmar/fakturirane.bg"
repo="${FAKTURIRANE_REPO:-$root/../fakturirane.bg}"

if ! git -C "$repo" rev-parse --git-dir >/dev/null 2>&1; then
    echo "Not a Git repository: $repo (set FAKTURIRANE_REPO to the main repository clone)." >&2
    exit 1
fi

if ! commit="$(git -C "$repo" rev-parse --verify --quiet "$ref^{commit}")"; then
    echo "Unknown ref '$ref' in $repo. Fetch it first, for example: git -C \"$repo\" fetch --tags origin" >&2
    exit 1
fi

tag=""
if git -C "$repo" rev-parse --verify --quiet "refs/tags/$ref" >/dev/null; then
    tag="$ref"
fi

if [ -n "$tag" ] && ! printf '%s' "$tag" | grep -Eq '^[A-Za-z0-9._/-]+$'; then
    echo "Unsupported characters in tag name: $tag" >&2
    exit 1
fi

tmp="$(mktemp "${TMPDIR:-/tmp}/fakturirane-spec.XXXXXX")"
trap 'rm -f "$tmp" "$tmp.source"' EXIT

if ! git -C "$repo" show "$commit:$source_path" >"$tmp"; then
    echo "The commit $commit has no $source_path." >&2
    exit 1
fi

node -e '
const fs = require("node:fs");
const doc = JSON.parse(fs.readFileSync(process.argv[1], "utf8"));
if (typeof doc.openapi !== "string" || !doc.openapi.startsWith("3.1.")) {
    console.error(`Expected an OpenAPI 3.1 document, found openapi=${JSON.stringify(doc.openapi)}.`);
    process.exit(1);
}
' "$tmp"

sha256="$("$root/scripts/sha256.sh" "$tmp")"

if [ -n "$tag" ]; then
    tag_json="\"$tag\""
    note="Copy of API release tag $tag."
else
    tag_json="null"
    note="Pre-release copy from commit $commit; stable SDK versions are released only from an approved API release tag."
fi

cat >"$tmp.source" <<JSON
{
    "sourceRepository": "$source_repository",
    "sourcePath": "$source_path",
    "commit": "$commit",
    "apiReleaseTag": $tag_json,
    "sha256": "$sha256",
    "note": "$note"
}
JSON

mv "$tmp" "$root/spec/v2.json"
mv "$tmp.source" "$root/spec/v2.source.json"
trap - EXIT

echo "spec/v2.json <- $repo@$commit${tag:+ (tag $tag)}"
echo "sha256 $sha256"
echo "Next: scripts/generate.sh, review the diff, then commit with scope 'spec'."
