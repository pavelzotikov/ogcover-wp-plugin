#!/usr/bin/env bash
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "$0")" && pwd)"
TARGET_DIR="${1:-$SCRIPT_DIR}"

# Backward-compatible wrapper; canonical implementation lives in package-plugin.sh
exec "$SCRIPT_DIR/package-plugin.sh" --wporg "$TARGET_DIR"
