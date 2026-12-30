#!/usr/bin/env bash
set -euo pipefail

PLUGIN_DIR="formula-price-sync"
COMMERCIAL_DIR="$PLUGIN_DIR/includes/Licensing"

if [[ ! -d "$PLUGIN_DIR" ]]; then
  echo "ERROR: $PLUGIN_DIR is missing."
  exit 1
fi

if [[ -d "$COMMERCIAL_DIR" ]]; then
  echo "FOUND: $COMMERCIAL_DIR (the commercial subsystem must be removed)"
  exit 1
fi

if grep -RInE \
  --exclude='*.mo' \
  --exclude='*.map' \
  'License_Guard|Rastchin_Adapter|Zhaket_Adapter|Zhaket_Guard|license-config|fps_license|license_key|license_blocked|fps_section_license|لایسنس' \
  "$PLUGIN_DIR"; then
  echo "FOUND: Dangling commercial licensing reference(s)."
  exit 1
fi

echo "OK: Commercial licensing subsystem and references are absent."
