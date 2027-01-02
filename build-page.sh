#!/bin/sh
# Builds the always-on page for static hosting. API_BASE is the scanner server's address.
set -eu
: "${API_BASE:?Set API_BASE, for example https://scanner.example.com}"
case "$API_BASE" in *[!A-Za-z0-9:/.-]*) echo "API_BASE is not a plain address" >&2; exit 1;; esac
mkdir -p public
sed "s#const API_BASE = \"\";#const API_BASE = \"${API_BASE%/}\";#" index.html > public/index.html
grep -q "const API_BASE = \"${API_BASE%/}\";" public/index.html
