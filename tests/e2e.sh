#!/usr/bin/env bash
# End-to-end checks against the running stack. Exits non-zero on the first failed assertion.
set -euo pipefail

API="${API_URL:-http://localhost:8080}"
WEB="${WEB_URL:-http://localhost:3000}"
EMAIL="e2e_$(date +%s)@example.com"
PASS="secret123"
FLOW='{"proto":"tcp","service":"http","state":"FIN","dur":0.12,"spkts":6,"dpkts":4,"sbytes":258,"dbytes":172,"rate":74.2,"sttl":252,"dttl":254}'

pass() { echo "  PASS: $1"; }
fail() { echo "  FAIL: $1"; exit 1; }
expect() { [ "$2" = "$3" ] && pass "$1" || fail "$1 (expected '$3', got '$2')"; }
status() { curl -s -o /dev/null -w '%{http_code}' "$@"; }

echo "Waiting for services (API + model + frontend)..."
for i in $(seq 1 60); do
  [ "$(status "$API/api/health" || true)" = "200" ] && [ "$(status "$WEB" || true)" = "200" ] && break
  [ "$i" = "60" ] && fail "services did not become ready"
  sleep 2
done
expect "API reports model service healthy" "$(curl -s "$API/api/health" | jq -r .inference)" ok

echo "Frontend"
curl -s "$WEB" | grep -q "Intrusion Detection" && pass "home page renders" || fail "home page missing title"

echo "CORS"
HEADERS=$(curl -s -i -X OPTIONS "$API/api/predict" \
  -H "Origin: $WEB" -H "Access-Control-Request-Method: POST" \
  -H "Access-Control-Request-Headers: authorization,content-type" | tr -d '\r')
echo "$HEADERS" | grep -qi "^access-control-allow-origin: $WEB" && pass "preflight allows frontend origin" || fail "CORS origin header missing"
echo "$HEADERS" | grep -qi "^access-control-allow-headers:.*authorization" && pass "preflight allows Authorization header" || fail "CORS headers missing"

echo "Auth"
expect "register" "$(status -X POST "$API/api/register" -d "{\"email\":\"$EMAIL\",\"password\":\"$PASS\"}")" 201
expect "duplicate register rejected" "$(status -X POST "$API/api/register" -d "{\"email\":\"$EMAIL\",\"password\":\"$PASS\"}")" 409
expect "wrong password rejected" "$(status -X POST "$API/api/login" -d "{\"email\":\"$EMAIL\",\"password\":\"wrong\"}")" 401
TOKEN=$(curl -s -X POST "$API/api/login" -d "{\"email\":\"$EMAIL\",\"password\":\"$PASS\"}" | jq -r .token)
[ -n "$TOKEN" ] && [ "$TOKEN" != "null" ] && pass "login returns token" || fail "login returned no token"

echo "Prediction"
expect "predict without token rejected" "$(status -X POST "$API/api/predict" -d "$FLOW")" 401
expect "predict with missing field rejected" "$(status -X POST "$API/api/predict" -H "Authorization: Bearer $TOKEN" -d '{"proto":"tcp"}')" 422
RESP=$(curl -s -X POST "$API/api/predict" -H "Authorization: Bearer $TOKEN" -d "$FLOW")
CLASS=$(echo "$RESP" | jq -r .class)
[ "$CLASS" = "Normal" ] || [ "$CLASS" = "Attack" ] && pass "model returned a class ($CLASS)" || fail "unexpected class '$CLASS'"
echo "$RESP" | jq -e '.confidence > 0 and .confidence <= 1' >/dev/null && pass "confidence is a valid probability" || fail "bad confidence"
ID=$(echo "$RESP" | jq -r .id)

echo "History"
expect "history has 1 entry" "$(curl -s "$API/api/history" -H "Authorization: Bearer $TOKEN" | jq length)" 1
DETAIL=$(curl -s "$API/api/history/$ID" -H "Authorization: Bearer $TOKEN")
expect "detail has the stored class" "$(echo "$DETAIL" | jq -r .class)" "$CLASS"
expect "detail has the submitted input" "$(echo "$DETAIL" | jq -r .input.proto)" tcp
expect "unknown history id is 404" "$(status "$API/api/history/99999" -H "Authorization: Bearer $TOKEN")" 404

echo "All E2E checks passed."
