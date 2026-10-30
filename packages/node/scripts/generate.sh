#!/usr/bin/env bash
# Regenerates src/generated from ../../spec/v2.json with the digest-pinned openapi-generator image.
#
#   scripts/generate.sh          regenerate src/generated
#   scripts/generate.sh --check  regenerate into a temporary directory and fail if src/generated differs
#
# The generated files are committed and never edited by hand. No post-processing is applied.
set -euo pipefail

package_dir="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
repo_dir="$(cd "${package_dir}/../.." && pwd)"
target_dir="${package_dir}/src/generated"
spec_file="${repo_dir}/spec/v2.json"
image_file="${repo_dir}/spec/generator-image.txt"

check=false
case "${1:-}" in
    '') ;;
    --check) check=true ;;
    *)
        echo "Usage: $0 [--check]" >&2
        exit 2
        ;;
esac

if [[ ! -f "${spec_file}" || ! -f "${image_file}" ]]; then
    echo "Missing ${spec_file} or ${image_file}." >&2
    exit 1
fi

image="$(tr -d '[:space:]' < "${image_file}")"
if [[ "${image}" != *@sha256:* ]]; then
    echo "The generator image in ${image_file} must be pinned by digest." >&2
    exit 1
fi

output_dir="$(mktemp -d)"
trap 'rm -rf "${output_dir}"' EXIT
cp "${package_dir}/.openapi-generator-ignore" "${output_dir}/.openapi-generator-ignore"

docker run --rm \
    --user "$(id -u):$(id -g)" \
    --volume "${repo_dir}/spec:/spec:ro" \
    --volume "${package_dir}/openapi-generator.yaml:/config/openapi-generator.yaml:ro" \
    --volume "${output_dir}:/out" \
    "${image}" generate \
    --input-spec /spec/v2.json \
    --config /config/openapi-generator.yaml \
    --output /out \
    > "${output_dir}.log" 2>&1 || {
    cat "${output_dir}.log" >&2
    rm -f "${output_dir}.log"
    exit 1
}
rm -f "${output_dir}.log"

if [[ "${check}" == true ]]; then
    if ! diff -r "${output_dir}" "${target_dir}"; then
        echo "src/generated is out of date with spec/v2.json. Run scripts/generate.sh and commit the result." >&2
        exit 1
    fi
    echo "src/generated is up to date."
    exit 0
fi

rm -rf "${target_dir}"
mkdir -p "$(dirname "${target_dir}")"
cp -R "${output_dir}" "${target_dir}"
chmod 755 "${target_dir}"
echo "Regenerated ${target_dir}."
