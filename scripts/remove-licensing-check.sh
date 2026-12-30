#!/usr/bin/env bash
set -euo pipefail

if [ -d "formula-price-sync/includes/Licensing" ]; then
  echo "FOUND: formula-price-sync/includes/Licensing (must be removed)"
  exit 1
fi

if grep -RInE "License_Guard|Rastchin_Adapter|Zhaket_Adapter|Zhaket_Guard|license-config" formula-price-sync/; then
  echo "FOUND: Dangling licensing references"
  exit 1
fi

echo "OK: No licensing files or references found."
