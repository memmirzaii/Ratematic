#!/usr/bin/env bash
set -euo pipefail

PLUGIN_DIR="formula-price-sync"
VERSION="${RELEASE_VERSION:-2.0.0}"
OUT_DIR="dist"
OUT_ZIP="$OUT_DIR/formula-price-sync-${VERSION}.zip"

if [[ ! -f "$PLUGIN_DIR/formula-price-sync.php" ]]; then
  echo "ERROR: Plugin entrypoint is missing: $PLUGIN_DIR/formula-price-sync.php" >&2
  exit 1
fi
if [[ ! "$VERSION" =~ ^[0-9A-Za-z.+_-]+$ ]]; then
  echo "ERROR: Invalid release version: $VERSION" >&2
  exit 1
fi
if ! command -v zip >/dev/null 2>&1; then
  echo "ERROR: zip is required to build the release archive." >&2
  exit 1
fi
if [[ -d "$PLUGIN_DIR/includes/Licensing" ]]; then
  echo "ERROR: The commercial licensing subsystem must be removed before packaging." >&2
  exit 1
fi
if grep -RInE 'License_Guard|Rastchin_Adapter|Zhaket_Adapter|Zhaket_Guard|license-config|fps_license|license_key|license_blocked|fps_section_license|لایسنس' "$PLUGIN_DIR" --exclude='*.mo'; then
  echo "ERROR: Commercial licensing references remain in the plugin source." >&2
  exit 1
fi

mkdir -p "$OUT_DIR"
rm -f "$OUT_ZIP"
zip -X -qr "$OUT_ZIP" "$PLUGIN_DIR" \
  -x "$PLUGIN_DIR/.git/*" \
  -x "$PLUGIN_DIR/node_modules/*" \
  -x "$PLUGIN_DIR/**/node_modules/*" \
  -x "$PLUGIN_DIR/includes/Licensing/*" \
  -x "$PLUGIN_DIR/tests/*" \
  -x "$PLUGIN_DIR/**/tests/*" \
  -x "$PLUGIN_DIR/.DS_Store" \
  -x "$PLUGIN_DIR/**/.DS_Store"

test -s "$OUT_ZIP"
unzip -Z1 "$OUT_ZIP" | grep -q '^formula-price-sync/formula-price-sync.php$'
if unzip -Z1 "$OUT_ZIP" | grep -q '/includes/Licensing/'; then
  echo "ERROR: Release archive contains the removed commercial subsystem." >&2
  exit 1
fi

echo "Built: $OUT_ZIP"
