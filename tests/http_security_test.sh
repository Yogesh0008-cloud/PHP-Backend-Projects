#!/usr/bin/env bash
set -euo pipefail

DOCROOT="${1:?Usage: http_security_test.sh <public-directory> <port>}"
PORT="${2:?Usage: http_security_test.sh <public-directory> <port>}"
BASE_URL="http://127.0.0.1:${PORT}"
TMP_DIR="$(mktemp -d)"
SERVER_LOG="${TMP_DIR}/php-server.log"
COOKIE_JAR="${TMP_DIR}/cookies.txt"
SERVER_PID=""

cleanup() {
  if [[ -n "${SERVER_PID}" ]]; then
    kill "${SERVER_PID}" 2>/dev/null || true
    wait "${SERVER_PID}" 2>/dev/null || true
  fi
  rm -rf "${TMP_DIR}"
}
trap cleanup EXIT

fail() { echo "FAIL: $1" >&2; cat "${SERVER_LOG}" >&2 || true; exit 1; }
expect_status() {
  local expected="$1" actual="$2" label="$3"
  [[ "${actual}" == "${expected}" ]] || fail "${label}: expected HTTP ${expected}, got ${actual}"
}
get_csrf() {
  local html="$1"
  printf '%s' "${html}" | sed -n 's/.*name="csrf" value="\([^"]*\)".*/\1/p' | head -n1
}

php -S "127.0.0.1:${PORT}" -t "${DOCROOT}" >"${SERVER_LOG}" 2>&1 &
SERVER_PID=$!

for attempt in $(seq 1 30); do
  if curl -fsS "${BASE_URL}/index.php" -o /dev/null 2>/dev/null; then break; fi
  sleep 1
done
kill -0 "${SERVER_PID}" 2>/dev/null || fail "PHP development server did not start."

login_html="$(curl -fsS -c "${COOKIE_JAR}" -b "${COOKIE_JAR}" "${BASE_URL}/index.php")"
csrf="$(get_csrf "${login_html}")"
[[ -n "${csrf}" ]] || fail "Could not read initial CSRF token."

suffix="$(php -r 'echo bin2hex(random_bytes(5));')"
email="http-test-${suffix}@example.test"
password="TestPass123!"

register_status="$(curl -sS -o "${TMP_DIR}/register.html" -w '%{http_code}' -c "${COOKIE_JAR}" -b "${COOKIE_JAR}" -L -X POST "${BASE_URL}/index.php" --data-urlencode "csrf=${csrf}" --data-urlencode 'auth_action=register' --data-urlencode "email=${email}" --data-urlencode "password=${password}")"
expect_status 200 "${register_status}" "Staff registration"
grep -q 'Signed in as' "${TMP_DIR}/register.html" || fail "Registration did not create an authenticated session."

csrf="$(get_csrf "$(cat "${TMP_DIR}/register.html")")"
[[ -n "${csrf}" ]] || fail "Could not read authenticated CSRF token."

status="$(curl -sS -o /dev/null -w '%{http_code}' -b "${COOKIE_JAR}" -X POST "${BASE_URL}/index.php" --data-urlencode 'action=create' --data-urlencode 'full_name=CSRF Attack' --data-urlencode 'email=csrf@example.test')"
expect_status 403 "${status}" "POST without CSRF token"

status="$(curl -sS -o /dev/null -w '%{http_code}' -b "${COOKIE_JAR}" "${BASE_URL}/admin-dashboard.php")"
expect_status 403 "${status}" "Staff access to admin dashboard"

status="$(curl -sS -o /dev/null -w '%{http_code}' -b "${COOKIE_JAR}" -X POST "${BASE_URL}/index.php" --data-urlencode "csrf=${csrf}" --data-urlencode 'action=delete' --data-urlencode 'id=1')"
expect_status 403 "${status}" "Staff delete attempt"

logout_status="$(curl -sS -o /dev/null -w '%{http_code}' -b "${COOKIE_JAR}" -c "${COOKIE_JAR}" -X POST "${BASE_URL}/index.php" --data-urlencode "csrf=${csrf}" --data-urlencode 'auth_action=logout')"
expect_status 303 "${logout_status}" "Logout"

logged_out="$(curl -fsS -c "${COOKIE_JAR}" -b "${COOKIE_JAR}" "${BASE_URL}/index.php")"
grep -q 'Create staff account' <<<"${logged_out}" || fail "Protected page did not return the login screen after logout."

login_csrf="$(get_csrf "${logged_out}")"
status="$(curl -sS -o "${TMP_DIR}/bad-login.html" -w '%{http_code}' -c "${COOKIE_JAR}" -b "${COOKIE_JAR}" -X POST "${BASE_URL}/index.php" --data-urlencode "csrf=${login_csrf}" --data-urlencode 'auth_action=login' --data-urlencode "email=${email}" --data-urlencode 'password=WrongPassword123!')"
expect_status 200 "${status}" "Invalid login response"
grep -q 'Incorrect email or password' "${TMP_DIR}/bad-login.html" || fail "Invalid credentials were not rejected."

echo "PASS: HTTP security checks for ${DOCROOT}."
