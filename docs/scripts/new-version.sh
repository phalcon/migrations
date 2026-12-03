#!/bin/bash

# Start a new documentation version from an existing one.
#
#   docs/scripts/new-version.sh 6.0 6.1
#
# Copies the content and the sidebar of the source version, changes the
# version prefix of the internal links, and writes the generated files
# (scripts/register-versions.mjs, run in the image phalcon-docs).
#
# Afterwards: edit the new content, and set PRERELEASES and STABLE_VERSIONS
# in src/lib/site.mjs.

set -e

FROM="$1"
TO="$2"
if [[ -z "${FROM}" || -z "${TO}" ]]; then
    echo "Usage: ${0} <from-version> <to-version>" >&2
    exit 1
fi

# The site folder (docs/) and the repository root.
cd "$(dirname "$0")/.."
REPO="$(cd .. && pwd)"

if [[ ! -d "src/content/docs-${FROM}" ]]; then
    echo "src/content/docs-${FROM} does not exist" >&2
    exit 1
fi
if [[ -e "src/content/docs-${TO}" ]]; then
    echo "src/content/docs-${TO} exists already" >&2
    exit 1
fi

cp -R "src/content/docs-${FROM}" "src/content/docs-${TO}"
cp "src/sidebar/${FROM}.mjs" "src/sidebar/${TO}.mjs"

# Internal links carry the version as URL prefix.
grep -rl "/${FROM}/" "src/content/docs-${TO}" "src/sidebar/${TO}.mjs" \
    | xargs -r sed -i "s|/${FROM}/|/${TO}/|g"

# The temp files of Node stay in docs/.tmp (ignored by git).
mkdir -p .tmp
docker image inspect phalcon-docs > /dev/null 2>&1 \
    || docker build -t phalcon-docs resources/docker
docker run --rm -v "${REPO}":/repo -w /repo/docs -e TMPDIR=/repo/docs/.tmp phalcon-docs \
    node scripts/register-versions.mjs

echo "Version ${TO} created from ${FROM}: src/content/docs-${TO}, src/sidebar/${TO}.mjs, src/pages/${TO}"
echo "Set PRERELEASES and STABLE_VERSIONS in src/lib/site.mjs"
