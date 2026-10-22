#!/usr/bin/env bash
set -euo pipefail

NEW_VERSION="${1:-}"

if [[ -z "$NEW_VERSION" ]]; then
    echo "Usage: bash scripts/bump-version.sh <x.y.z>"
    exit 1
fi

WEBAPP_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
ANDROID_DIR="$(cd "$WEBAPP_DIR/../../AndroidStudioProjects/P2P_Copier_App" && pwd)"

echo "==> Updating WebApp VERSION to $NEW_VERSION"
echo "$NEW_VERSION" > "$WEBAPP_DIR/VERSION"

if [[ -d "$ANDROID_DIR" ]]; then
    echo "==> Updating Android App VERSION to $NEW_VERSION"
    echo "$NEW_VERSION" > "$ANDROID_DIR/VERSION"
fi

echo "[OK] Version bumped to $NEW_VERSION across ecosystem."
