#!/usr/bin/env bash
# Verifies that spec/v2.json matches the digest recorded in spec/v2.source.json.
#
# Usage: scripts/verify-spec.sh [--release <version>]
#   --release <version>  also require an API release tag when <version> is a stable SemVer version
#                        (no pre-release suffix such as -alpha.1 or -rc.1).
set -euo pipefail

root="$(cd "$(dirname "$0")/.." && pwd)"
release_version=""

while [ "$#" -gt 0 ]; do
    case "$1" in
        --release)
            release_version="${2:-}"
            if [ -z "$release_version" ]; then
                echo "--release requires a version." >&2
                exit 2
            fi
            shift 2
            ;;
        *)
            echo "Usage: $0 [--release <version>]" >&2
            exit 2
            ;;
    esac
done

actual="$("$root/scripts/sha256.sh" "$root/spec/v2.json")"

node -e '
const fs = require("node:fs");
const [sourceFile, actual, releaseVersion] = process.argv.slice(1);
const source = JSON.parse(fs.readFileSync(sourceFile, "utf8"));
if (source.sha256 !== actual) {
    console.error(`spec/v2.json digest ${actual} does not match spec/v2.source.json (${source.sha256}).`);
    console.error("Update the spec only with scripts/fetch-spec.sh.");
    process.exit(1);
}
if (releaseVersion) {
    if (!/^\d+\.\d+\.\d+(-[0-9A-Za-z.-]+)?$/.test(releaseVersion)) {
        console.error(`Not a SemVer version: ${releaseVersion}`);
        process.exit(1);
    }
    const stable = !releaseVersion.includes("-");
    if (stable && !source.apiReleaseTag) {
        console.error(`Stable version ${releaseVersion} requires a spec from an approved API release tag;`);
        console.error("spec/v2.source.json has apiReleaseTag null. Release a pre-release version or update the spec.");
        process.exit(1);
    }
}
console.log(`spec/v2.json ok (sha256 ${actual}, apiReleaseTag ${source.apiReleaseTag ?? "null"}).`);
' "$root/spec/v2.source.json" "$actual" "$release_version"
