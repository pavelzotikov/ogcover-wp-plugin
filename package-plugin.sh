#!/usr/bin/env bash
set -euo pipefail

# Usage: ./package-plugin.sh [target_dir]
# target_dir: optional output directory for resulting zip archive

PLUGIN_NAME="ogcover-wp-plugin"
ZIP_NAME="${PLUGIN_NAME}.zip"
SCRIPT_DIR="$(cd "$(dirname "$0")" && pwd)"
TARGET_DIR="${1:-$SCRIPT_DIR}"

if [[ -n "${1:-}" ]]; then
  TARGET_DIR="$(cd "$SCRIPT_DIR" && mkdir -p "$TARGET_DIR" && cd "$TARGET_DIR" && pwd)"
else
  mkdir -p "$TARGET_DIR"
fi

WORK_DIR="$(mktemp -d)"
cleanup() {
  rm -rf "$WORK_DIR"
}
trap cleanup EXIT

mkdir -p "$WORK_DIR/$PLUGIN_NAME"
cp "$SCRIPT_DIR/ogcover.php" "$SCRIPT_DIR/readme.txt" "$SCRIPT_DIR/README.md" "$SCRIPT_DIR/README.ru.md" "$SCRIPT_DIR/CHANGELOG.md" "$SCRIPT_DIR/LICENSE" "$WORK_DIR/$PLUGIN_NAME/"
cp -R "$SCRIPT_DIR/includes" "$WORK_DIR/$PLUGIN_NAME/"
if [[ -d "$SCRIPT_DIR/assets" ]]; then
  cp -R "$SCRIPT_DIR/assets" "$WORK_DIR/$PLUGIN_NAME/"
fi

(
  cd "$WORK_DIR"
  zip -rq "$ZIP_NAME" "$PLUGIN_NAME"
)

mv "$WORK_DIR/$ZIP_NAME" "$TARGET_DIR/$ZIP_NAME"
echo "Plugin packaged: $TARGET_DIR/$ZIP_NAME"
