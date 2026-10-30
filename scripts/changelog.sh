#!/usr/bin/env bash
# Reads a Keep a Changelog file.
#
# Usage:
#   scripts/changelog.sh top <CHANGELOG.md>             prints the newest released version
#   scripts/changelog.sh notes <CHANGELOG.md> <version> prints that version's section body
#
# Release headings look like "## [1.2.3] - 2026-10-30" (brackets optional); "## [Unreleased]" is skipped.
set -euo pipefail

usage() {
    echo "Usage: $0 top <file> | $0 notes <file> <version>" >&2
    exit 2
}

[ "$#" -ge 2 ] || usage
command="$1"
file="$2"

if [ ! -f "$file" ]; then
    echo "Changelog not found: $file" >&2
    exit 1
fi

case "$command" in
    top)
        version="$(sed -nE 's/^## \[?v?([0-9]+\.[0-9]+\.[0-9]+(-[0-9A-Za-z.-]+)?)\]?([[:space:]].*)?$/\1/p' "$file" | head -n 1)"
        if [ -z "$version" ]; then
            echo "No released version heading found in $file." >&2
            exit 1
        fi
        printf '%s\n' "$version"
        ;;
    notes)
        [ "$#" -eq 3 ] || usage
        awk -v version="$3" '
            /^## / {
                if (printing) { exit }
                heading = $0
                sub(/^## \[?v?/, "", heading)
                sub(/[] ].*$/, "", heading)
                if (heading == version) { printing = 1; found = 1; next }
            }
            printing { print }
            END { if (!found) { exit 1 } }
        ' "$file" || {
            echo "Version $3 not found in $file." >&2
            exit 1
        }
        ;;
    *)
        usage
        ;;
esac
