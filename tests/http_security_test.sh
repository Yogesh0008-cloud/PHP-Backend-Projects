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

register_status="$(curl -sS -o "${TMP_DIR}/register.html" -w '%{http_code}' -c "${COOKIE_JAR}" -b "${COOKIE_JAR}" -L "${BASE_URL}/index.php" --data-urlencode "csrf=${csrf}" --data-urlencode 'auth_action=register' --data-urlencode "email=${email}" --data-urlencode "password=${password}")"
expect_status 200 "${register_status}" "Staff registration"
grep -q 'Check your email for a verification link' "${TMP_DIR}/register.html" || fail "Registration did not ask the user to verify their email."

unverified_csrf="$(get_csrf "$(cat "${TMP_DIR}/register.html")")"
unverified_status="$(curl -sS -o "${TMP_DIR}/unverified-login.html" -w '%{http_code}' -c "${COOKIE_JAR}" -b "${COOKIE_JAR}" "${BASE_URL}/index.php" --data-urlencode "csrf=${unverified_csrf}" --data-urlencode 'auth_action=login' --data-urlencode "email=${email}" --data-urlencode "password=${password}")"
expect_status 200 "${unverified_status}" "Unverified account login response"
grep -q 'Please verify your email address' "${TMP_DIR}/unverified-login.html" || fail "Unverified account was not blocked from login."

# Simulate a delivered verification link. Merely opening it must not activate the account.
verification_token="$(php -r 'echo bin2hex(random_bytes(32));')"
php -r '
$pdo = new PDO(
    "mysql:host=" . getenv("DB_HOST") . ";dbname=" . getenv("DB_NAME") . ";charset=utf8mb4",
    getenv("DB_USER"),
    getenv("DB_PASS"),
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
);
$user = $pdo->prepare("SELECT id FROM users WHERE email = ?");
$user->execute([$argv[1]]);
$userId = (int)$user->fetchColumn();
$token = $pdo->prepare("INSERT INTO email_verification_tokens (user_id, email, token_hash, requested_ip, expires_at) VALUES (?, ?, ?, ?, DATE_ADD(NOW(), INTERVAL 24 HOUR))");
$token->execute([$userId, $argv[1], hash("sha256", $argv[2]), "127.0.0.1"]);
' "${email}" "${verification_token}"

verify_page="$(curl -fsS -c "${COOKIE_JAR}" -b "${COOKIE_JAR}" "${BASE_URL}/verify-email.php?token=${verification_token}")"
grep -q 'Confirm email address' <<<"${verify_page}" || fail "GET verification page did not show an explicit confirmation form."
still_unverified="$(php -r '
$pdo = new PDO("mysql:host=" . getenv("DB_HOST") . ";dbname=" . getenv("DB_NAME"), getenv("DB_USER"), getenv("DB_PASS"));
$q = $pdo->prepare("SELECT email_verified_at IS NULL FROM users WHERE email = ?");
$q->execute([$argv[1]]);
echo (int)$q->fetchColumn();
' "${email}")"
[[ "${still_unverified}" == "1" ]] || fail "Opening the verification link activated the account without confirmation."

verify_csrf="$(get_csrf "${verify_page}")"
[[ -n "${verify_csrf}" ]] || fail "Could not read verification confirmation CSRF token."
verify_bad_status="$(curl -sS -o /dev/null -w '%{http_code}' -b "${COOKIE_JAR}" -X POST "${BASE_URL}/verify-email.php" --data-urlencode 'action=verify' --data-urlencode "token=${verification_token}")"
expect_status 403 "${verify_bad_status}" "Verification confirmation without CSRF token"

verify_status="$(curl -sS -o "${TMP_DIR}/verified-email.html" -w '%{http_code}' -c "${COOKIE_JAR}" -b "${COOKIE_JAR}" -X POST "${BASE_URL}/verify-email.php" --data-urlencode "csrf=${verify_csrf}" --data-urlencode 'action=verify' --data-urlencode "token=${verification_token}")"
expect_status 200 "${verify_status}" "Email verification confirmation"
grep -q 'Your email address is verified' "${TMP_DIR}/verified-email.html" || fail "Explicit confirmation did not verify the email."

# The account is now verified and can be used for authenticated-route checks.
php -r '
$pdo = new PDO(
    "mysql:host=" . getenv("DB_HOST") . ";dbname=" . getenv("DB_NAME") . ";charset=utf8mb4",
    getenv("DB_USER"),
    getenv("DB_PASS"),
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
);
$q = $pdo->prepare("UPDATE users SET email_verified_at = NOW() WHERE email = ?");
$q->execute([$argv[1]]);
' "${email}"

csrf="$(get_csrf "$(cat "${TMP_DIR}/register.html")")"
[[ -n "${csrf}" ]] || fail "Could not read registration CSRF token."
login_status="$(curl -sS -o "${TMP_DIR}/verified-login.html" -w '%{http_code}' -c "${COOKIE_JAR}" -b "${COOKIE_JAR}" -L "${BASE_URL}/index.php" --data-urlencode "csrf=${csrf}" --data-urlencode 'auth_action=login' --data-urlencode "email=${email}" --data-urlencode "password=${password}")"
expect_status 200 "${login_status}" "Verified account login"
grep -q 'Signed in as' "${TMP_DIR}/verified-login.html" || fail "Verified account could not sign in."

csrf="$(get_csrf "$(cat "${TMP_DIR}/verified-login.html")")"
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
