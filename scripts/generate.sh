#!/usr/bin/env bash
# Regenerates the generated layer of every package from spec/v2.json.
#
# Usage: scripts/generate.sh [--check]
#   --check  regenerate into a temporary directory and fail if committed generated code differs.
#
# Every directory in packages/ is an SDK and owns its generator call in packages/<sdk>/scripts/generate.sh,
# so adding an SDK needs no change here. A package without that script is skipped with a notice, unless
# SDK_GENERATE_REQUIRE_ALL=1 (used in CI), which turns it into a failure.
set -euo pipefail

root="$(cd "$(dirname "$0")/.." && pwd)"

for arg in "$@"; do
    case "$arg" in
        --check) ;;
        *)
            echo "Usage: $0 [--check]" >&2
            exit 2
            ;;
    esac
done

"$root/scripts/verify-spec.sh"

failed=0
found=0
for package_dir in "$root"/packages/*/; do
    [ -d "$package_dir" ] || continue
    package="$(basename "$package_dir")"
    found=1
    script="${package_dir}scripts/generate.sh"
    if [ ! -f "$script" ]; then
        if [ "${SDK_GENERATE_REQUIRE_ALL:-0}" = "1" ]; then
            echo "$package: packages/$package/scripts/generate.sh is missing." >&2
            failed=1
        else
            echo "$package: skipped, packages/$package/scripts/generate.sh does not exist yet."
        fi
        continue
    fi

    echo "$package: running packages/$package/scripts/generate.sh $*"
    if ! (cd "$package_dir" && bash scripts/generate.sh "$@"); then
        echo "$package: generation failed." >&2
        failed=1
    fi
done

if [ "$found" = 0 ]; then
    echo "No packages found in packages/." >&2
    exit 1
fi

exit "$failed"
