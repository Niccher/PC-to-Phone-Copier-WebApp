#!/usr/bin/env bash
# End-to-end API smoke test for P2P Copier WebApp (run against a live instance)
# Usage: bash scripts/smoke-test.sh [BASE_URL]
set -euo pipefail

BASE_URL="${1:-http://127.0.0.1}"
echo "==> Running P2P Copier smoke tests against ${BASE_URL}"

echo -n "1. GET /api/v1/ping ... "
PING=$(curl -sS -f "${BASE_URL}/api/v1/ping")
echo "$PING" | grep -q '"status":"online"' && echo "OK" || { echo "FAIL: $PING"; exit 1; }

echo -n "2. GET /api/v1/version ... "
VER=$(curl -sS -f "${BASE_URL}/api/v1/version")
echo "$VER" | grep -q '"success":true' && echo "OK" || { echo "FAIL: $VER"; exit 1; }

echo -n "3. GET / (QR Landing Page) ... "
HTTP_CODE=$(curl -sS -o /dev/null -w "%{http_code}" "${BASE_URL}/")
[ "$HTTP_CODE" -eq 200 ] && echo "OK (200)" || { echo "FAIL (${HTTP_CODE})"; exit 1; }

echo -n "4. GET /home/files without session redirects to / ... "
REDIRECT_CODE=$(curl -sS -o /dev/null -w "%{http_code}" "${BASE_URL}/home/files")
[ "$REDIRECT_CODE" -eq 302 ] || [ "$REDIRECT_CODE" -eq 303 ] && echo "OK (${REDIRECT_CODE})" || { echo "FAIL (${REDIRECT_CODE})"; exit 1; }

echo -n "5. GET /api/v1/files without X-Device-UUID returns 401 ... "
UNAUTH_CODE=$(curl -sS -o /dev/null -w "%{http_code}" "${BASE_URL}/api/v1/files")
[ "$UNAUTH_CODE" -eq 401 ] && echo "OK (401)" || { echo "FAIL (${UNAUTH_CODE})"; exit 1; }

echo -n "6. POST /api/v1/device/register ... "
REG=$(curl -sS -X POST "${BASE_URL}/api/v1/device/register" \
  -H "Content-Type: application/json" \
  -d '{"device_Brand":"SmokeTest","device_Model":"CI-Runner","device_Manufacturer":"QA","device_Fingerprint":"smoke-test-fp-001"}')
echo "$REG" | grep -q '"dev_uuid"' && echo "OK" || { echo "FAIL: $REG"; exit 1; }

echo "✓ All smoke tests passed!"
