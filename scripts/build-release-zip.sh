#!/usr/bin/env bash
set -euo pipefail

bash "$(dirname "$0")/remove-licensing-check.sh"

mkdir -p dist
PLUGIN_DIR="formula-price-sync"
VERSION="${RELEASE_VERSION:-2.0.0}"
OUT_ZIP="dist/formula-price-sync-${VERSION}.zip"

rm -f "$OUT_ZIP"
zip -r "$OUT_ZIP" "$PLUGIN_DIR" \
  -x "*/.git/*" \
  -x "*/node_modules/*" \
  -x "*/includes/Licensing/*" \
  -x "*/tests/*" \
  -x "*.DS_Store"

echo "Built: $OUT_ZIP"
