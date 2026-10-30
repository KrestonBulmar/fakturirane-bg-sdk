#!/usr/bin/env bash
# Prints the SHA-256 hex digest of a file using whichever tool the platform provides.
set -euo pipefail

if command -v sha256sum >/dev/null 2>&1; then
    sha256sum "$1" | cut -d ' ' -f 1
else
    shasum -a 256 "$1" | cut -d ' ' -f 1
fi
