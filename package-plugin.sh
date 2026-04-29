#!/usr/bin/env bash
set -euo pipefail

# Usage:
#   ./package-plugin.sh [--github|--wporg] [target_dir]
# Modes:
#   --github  Build GitHub release zip (default): ogcover-wp-plugin.zip
#   --wporg   Build WordPress.org-friendly zip:  ogcover-generator.zip

SCRIPT_DIR="$(cd "$(dirname "$0")" && pwd)"
MODE="github"
TARGET_DIR="$SCRIPT_DIR"

usage() {
  cat <<'EOF'
Usage: ./package-plugin.sh [--github|--wporg] [target_dir]

  --github   Build GitHub release archive (default)
  --wporg    Build WordPress.org-safe archive
  -h, --help Show this help
EOF
}

while [[ $# -gt 0 ]]; do
  case "$1" in
    --github)
      MODE="github"
      shift
      ;;
    --wporg)
      MODE="wporg"
      shift
      ;;
    -h|--help)
      usage
      exit 0
      ;;
    *)
      if [[ "$1" == -* ]]; then
        echo "Unknown flag: $1" >&2
        usage >&2
        exit 1
      fi
      TARGET_DIR="$1"
      shift
      ;;
  esac
done

TARGET_DIR="$(cd "$SCRIPT_DIR" && mkdir -p "$TARGET_DIR" && cd "$TARGET_DIR" && pwd)"

if [[ "$MODE" == "wporg" ]]; then
  PLUGIN_NAME="ogcover-generator"
  ZIP_NAME="ogcover-generator.zip"
  INCLUDE_RU_README="0"
else
  PLUGIN_NAME="ogcover-wp-plugin"
  ZIP_NAME="ogcover-wp-plugin.zip"
  INCLUDE_RU_README="1"
fi

WORK_DIR="$(mktemp -d)"
cleanup() {
  rm -rf "$WORK_DIR"
}
trap cleanup EXIT

mkdir -p "$WORK_DIR/$PLUGIN_NAME"

cp \
  "$SCRIPT_DIR/ogcover.php" \
  "$SCRIPT_DIR/readme.txt" \
  "$SCRIPT_DIR/README.md" \
  "$SCRIPT_DIR/CHANGELOG.md" \
  "$SCRIPT_DIR/LICENSE" \
  "$WORK_DIR/$PLUGIN_NAME/"

if [[ "$INCLUDE_RU_README" == "1" ]]; then
  cp "$SCRIPT_DIR/README.ru.md" "$WORK_DIR/$PLUGIN_NAME/"
fi

cp -R "$SCRIPT_DIR/includes" "$WORK_DIR/$PLUGIN_NAME/"
if [[ -d "$SCRIPT_DIR/assets" ]]; then
  cp -R "$SCRIPT_DIR/assets" "$WORK_DIR/$PLUGIN_NAME/"
  if [[ "$MODE" == "wporg" ]]; then
    rm -f "$WORK_DIR/$PLUGIN_NAME/assets/screenshot-"*.png
  fi
fi

(
  cd "$WORK_DIR"
  zip -rq "$ZIP_NAME" "$PLUGIN_NAME"
)

mv "$WORK_DIR/$ZIP_NAME" "$TARGET_DIR/$ZIP_NAME"
echo "Plugin packaged ($MODE): $TARGET_DIR/$ZIP_NAME"
