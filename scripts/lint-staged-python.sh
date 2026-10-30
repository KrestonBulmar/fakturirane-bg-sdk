#!/usr/bin/env bash
# Formats and lints staged Python files with ruff from packages/python/.venv.
# Skips with a notice when the Python package's virtual environment has not been created yet.
set -euo pipefail

root="$(cd "$(dirname "$0")/.." && pwd)"
python_dir="$root/packages/python"
ruff="$python_dir/.venv/bin/ruff"

if [ "$#" -eq 0 ]; then
    exit 0
fi

if [ ! -x "$ruff" ]; then
    echo "lint-staged: packages/python/.venv has no ruff; create it as described in packages/python/README.md (Development) to format Python files." >&2
    exit 0
fi

# force-exclude in pyproject.toml keeps the generated layer excluded even when its files are passed explicitly.
cd "$python_dir"
"$ruff" format --force-exclude -- "$@"
exec "$ruff" check --fix --force-exclude -- "$@"
