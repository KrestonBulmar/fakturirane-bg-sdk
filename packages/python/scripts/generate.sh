#!/usr/bin/env bash
# Regenerates src/fakturirane_bg/generated from ../../spec/v2.json with the pinned openapi-generator image.
#
#   scripts/generate.sh          regenerate src/fakturirane_bg/generated in place
#   scripts/generate.sh --check  regenerate into a temporary directory and fail
#                                if the committed src/fakturirane_bg/generated differs
#
# The generator writes into a temporary directory; only its fakturirane_bg/generated/ tree is copied
# into src/fakturirane_bg/generated. No post-processing is applied. Never edit the generated layer by hand.
set -euo pipefail

package_dir="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
spec_dir="$(cd "${package_dir}/../../spec" && pwd)"
target="${package_dir}/src/fakturirane_bg/generated"

check=false
case "${1:-}" in
    --check) check=true ;;
    "") ;;
    *) echo "usage: $0 [--check]" >&2; exit 2 ;;
esac

image="$(tr -d '[:space:]' < "${spec_dir}/generator-image.txt")"
if [[ "${image}" != *@sha256:* ]]; then
    echo "The generator image in ${spec_dir}/generator-image.txt must be pinned by digest." >&2
    exit 1
fi

work="$(mktemp -d "${TMPDIR:-/tmp}/fakturirane-python-gen.XXXXXX")"
trap 'rm -rf -- "${work:?}"' EXIT
mkdir -p "${work}/out"

docker run --rm \
    --user "$(id -u):$(id -g)" \
    --volume "${spec_dir}:/spec:ro" \
    --volume "${package_dir}/openapi-generator.yaml:/config/openapi-generator.yaml:ro" \
    --volume "${package_dir}/.openapi-generator-ignore:/config/.openapi-generator-ignore:ro" \
    --volume "${work}/out:/out" \
    "${image}" generate \
    --config /config/openapi-generator.yaml \
    --input-spec /spec/v2.json \
    --output /out \
    --ignore-file-override /config/.openapi-generator-ignore \
    > "${work}/generator.log" 2>&1 \
    || { cat "${work}/generator.log" >&2; exit 1; }

generated="${work}/out/fakturirane_bg/generated"
if [ ! -d "${generated}" ]; then
    cat "${work}/generator.log" >&2
    echo "generator produced no fakturirane_bg/generated/ directory" >&2
    exit 1
fi

if [ "${check}" = true ]; then
    # Bytecode caches from local test runs are not part of the generated layer.
    if diff -r -x __pycache__ "${generated}" "${target}" > "${work}/diff.txt"; then
        echo "src/fakturirane_bg/generated is up to date with ../../spec/v2.json"
        exit 0
    fi
    head -n 200 "${work}/diff.txt" >&2
    echo "src/fakturirane_bg/generated is out of date; run scripts/generate.sh and commit the result" >&2
    exit 1
fi

mkdir -p "${target}"
find "${target}" -mindepth 1 -delete
cp -R "${generated}/." "${target}/"
echo "Regenerated ${target}"
