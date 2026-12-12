#!/usr/bin/env bash
set -euo pipefail

ref="${1:-HEAD}"
out="${2:-build/MauticFlarumSyncBundle-1.0.11.zip}"
mkdir -p "$(dirname "$out")"
rm -f "$out" "$out.sha256"
git archive --format=zip --prefix=MauticFlarumSyncBundle/ --output="$out" "$ref"
if command -v sha256sum >/dev/null 2>&1; then
    sha256sum "$out" | tee "$out.sha256"
elif command -v shasum >/dev/null 2>&1; then
    shasum -a 256 "$out" | tee "$out.sha256"
else
    echo 'No SHA-256 utility found (expected sha256sum or shasum).' >&2
    exit 1
fi
