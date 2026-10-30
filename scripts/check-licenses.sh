#!/usr/bin/env bash
# Verifies that every package in packages/ ships a LICENSE identical to the root LICENSE.
#
# Usage: scripts/check-licenses.sh
#
# Each package is published on its own (the PHP package from a read-only split of packages/php), so each
# must carry the license file itself.
set -euo pipefail

root="$(cd "$(dirname "$0")/.." && pwd)"
failed=0

for package_dir in "$root"/packages/*/; do
    [ -d "$package_dir" ] || continue
    package="$(basename "$package_dir")"
    if ! cmp -s "$root/LICENSE" "${package_dir}LICENSE"; then
        echo "packages/$package/LICENSE is missing or differs from the root LICENSE." >&2
        failed=1
    fi
done

if [ "$failed" = 0 ]; then
    echo "Every package LICENSE matches the root LICENSE."
fi

exit "$failed"
