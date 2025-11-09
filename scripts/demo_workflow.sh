#!/usr/bin/env bash
set -euo pipefail

if ! command -v jq >/dev/null 2>&1; then
  echo "[ERROR] This demo requires 'jq'. Install it (e.g. brew install jq) and retry." >&2
  exit 1
fi

BASE_URL=${BASE_URL:-http://127.0.0.1:8000}
PERIOD_CODE=${PERIOD_CODE:-2025-10}
CONTROLLER_USER=${CONTROLLER_USER:-test@example.com}
APPROVER_USER=${APPROVER_USER:-approver@example.com}
PASSWORD=${PASSWORD:-password}
ACCEPT_HEADER="Accept: application/json"

function press_enter() {
  read -rp $'\nPress Enter to continue...'
}

function curl_auth() {
  local user=$1
  shift
  curl -sS -u "$user:$PASSWORD" -H "$ACCEPT_HEADER" "$@"
}

cat <<"BANNER"
============================================================
 Period-End Closing Demo
============================================================
This walkthrough will:
  1. Run sales->accounting sync (idempotent)
  2. Close the accounting period
  3. Show the trial balance report
  4. Reopen the period with a sample adjustment

Credentials used:
  Controller  : ${CONTROLLER_USER}
  Approver    : ${APPROVER_USER}
  Password    : ${PASSWORD}

Make sure `php artisan serve` is running at ${BASE_URL}
============================================================
BANNER

press_enter

echo "[1/4] Running sales:sync (may print 'already posted' messages)..."
php artisan sales:sync || true

echo "✔ Sales sync completed."
press_enter

echo "[2/4] Closing accounting period ${PERIOD_CODE} as controller..."
close_response=$(curl_auth "$CONTROLLER_USER" -X POST "$BASE_URL/api/periods/$PERIOD_CODE/close" -w '\n')
close_status=$(echo "$close_response" | jq -r '.status // empty')

echo "$close_response" | jq .

if [[ "$close_status" != "published" ]]; then
  echo "⚠ The period did not reach 'published' status (status=$close_status). Check logs if needed." >&2
  exit 1
fi

echo "✔ Period closed successfully."
press_enter

echo "[3/4] Fetching period report..."
report=$(curl_auth "$CONTROLLER_USER" "$BASE_URL/api/periods/$PERIOD_CODE/report" -w '\n')
echo "$report" | jq .

echo "✔ Report retrieved."
press_enter

echo "[4/4] Reopening period with approver role..."
reopen_payload=$(jq -n '{reason: "Demo adjustment"}')
reopen_response=$(curl_auth "$APPROVER_USER" -X POST -H "Content-Type: application/json" -d "$reopen_payload" "$BASE_URL/api/periods/$PERIOD_CODE/reopen" -w '\n')
echo "$reopen_response" | jq .

reopen_status=$(echo "$reopen_response" | jq -r '.status // empty')
if [[ "$reopen_status" != "open" ]]; then
  echo "⚠ Reopen response did not return 'open' status (status=$reopen_status)." >&2
  exit 1
fi

echo "============================================================"
echo "Workflow complete. Period is back in OPEN status."
echo "You can rerun sales:sync and close again if desired."
echo "============================================================"
