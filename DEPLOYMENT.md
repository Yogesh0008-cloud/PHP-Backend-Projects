# Deployment and Security Checklist

Use this checklist before exposing either application to the public internet.

## 1. Server configuration
- Use a supported PHP 8.x release and MySQL 8.x.
- Enable PDO MySQL and mbstring.
- Set the web server document root to the selected project's `public/` directory. Do not expose `config/`, SQL files, tests, or migration scripts over HTTP.
- Configure `DB_HOST`, `DB_NAME`, `DB_USER`, and `DB_PASS` as server environment variables. Never commit production credentials.
- Use a dedicated MySQL account with access only to the application's database; do not use the MySQL root account.

## 2. HTTPS and PHP sessions
- Serve the application only over HTTPS.
- Configure PHP session cookies with `Secure`, `HttpOnly`, and `SameSite=Lax`.
- Keep PHP error display disabled in production and send errors to protected server logs.
- Keep PHP and MySQL patched and remove unused sample files from the public web root.

## 3. Database setup
- Back up an existing database before running any migration.
- For a new installation, import the selected project's `schema.sql`.
- For an existing installation, apply that project's migration scripts in order and verify the resulting tables before deployment.
- Promote the first administrator using a trusted database account. Do not expose role promotion as a public registration option.
- Create and test a backup schedule. Periodically test restoring a backup to a separate database.

## 4. Application security
- Use strong, unique passwords for administrator accounts.
- Restrict database credentials and server file permissions.
- Use fictional or anonymized data in development and test environments.
- Review access logs and database backups as sensitive information.
- Do not treat this learning project as a compliance-certified or independently penetration-tested system.

## 5. Password reset email configuration
- Set `APP_BASE_URL` separately for each app to the HTTPS URL of its `public/` directory (the folder containing `password-reset.php`). Do not derive reset links from an incoming Host header.
- Set `RESET_FROM_EMAIL` to a verified sender address and configure the hosting provider's PHP mail transport or SMTP relay.
- Apply each app's `migration-password-reset.sql` to existing databases; fresh installs use the updated `schema.sql`.
- Test delivery, expiry, one-time use, and invalid-token handling before launch. If mail is not configured, requests still return a generic message but no email will be delivered.

## 6. Email verification setup
- Back up existing databases, then apply each app's `migration-email-verification.sql`. Existing accounts are marked verified to preserve access; new registrations must verify before login.
- Fresh installations use the updated `schema.sql` files.
- Configure `APP_BASE_URL` to each app's HTTPS `public/` URL and configure `RESET_FROM_EMAIL` plus the hosting provider's PHP mail transport/SMTP relay. The same settings are used by password reset and verification emails.
- Test registration, blocked login before verification, opening a verification link without confirming (must not activate the account), explicit confirmation by POST with CSRF protection, expired/used links, and resend throttling. Email scanners that only follow GET links cannot activate accounts. If email is not configured, new users cannot complete verification.

## 7. Two-factor authentication
- Back up each database, then apply the app's `migration-two-factor-auth.sql`; fresh installs use the updated `schema.sql`.
- Generate a unique 32-byte encryption key per environment with `php -r 'echo base64_encode(random_bytes(32)), PHP_EOL;'` and store it as `TWO_FACTOR_ENCRYPTION_KEY` in the server environment. Never commit this key.
- Back up the encryption key in a secure secrets manager. Losing it makes existing encrypted authenticator secrets unreadable.
- Users can enroll from the `Two-factor authentication` link after signing in. Test enrollment, valid and invalid codes, challenge expiry, attempt limits, and disabling with both password and current code.
- 2FA is optional per user; users who enable it must complete an authenticator challenge at each login.

## 9. Automated checks
GitHub Actions runs PHP syntax checks, authentication helper tests, MySQL integration tests, and HTTP security checks for both applications. A successful workflow is useful evidence, but it does not replace manual deployment testing or a security review.

## 10. Smoke test after deployment
1. Open the application over HTTPS.
2. Register a staff account and verify that it receives only the staff role.
3. Sign in and verify that the dashboard loads.
4. Verify staff cannot open administrator-only pages or modify another user's records.
5. Verify logout ends the session.
6. Review server logs for PHP warnings, database errors, or exposed secrets.

## 8. Account security email notifications
- Alerts are sent after successful sign-in (including successful authenticator challenges), password resets, and enabling or disabling two-factor authentication.
- Notifications use APP_BASE_URL, RESET_FROM_EMAIL, and the configured PHP mail transport/SMTP relay.
- Alerts include the event and UTC timestamp, plus source IP for sign-ins. They never include passwords, reset tokens, or authenticator secrets.
- If delivery fails, the failure is logged; the account action is not rolled back.
