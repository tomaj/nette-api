#!/usr/bin/env bash
# Prints the body of one version's section in CHANGELOG.md, without its heading.
# Usage: release-notes.sh <version> [changelog]
# Fails when the changelog has no "## [<version>]" section, so an empty release is never created.
set -euo pipefail

version="${1:?usage: release-notes.sh <version> [changelog]}"
changelog="${2:-CHANGELOG.md}"

body="$(awk -v heading="## [${version}]" '
    /^## / {
        if (found) exit
        if (index($0, heading) == 1) { found = 1; next }
    }
    found { print }
' "$changelog")"

if [ -z "$(printf '%s' "$body" | tr -d '[:space:]')" ]; then
    echo "release-notes.sh: no non-empty section \"## [${version}]\" in ${changelog}" >&2
    exit 1
fi

# Drop the blank lines that separate the heading from the body and the next heading.
printf '%s\n' "$body" | sed -e '/./,$!d'
