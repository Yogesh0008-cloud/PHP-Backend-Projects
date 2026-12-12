# Inventory Management System

Core PHP + MySQL product and stock tracking application with authentication and role-based record access.

## Features
- Register and log in with securely hashed passwords.
- New accounts receive the staff role; trusted admins can promote accounts.
- Staff can create and view only products they created and record stock movements for those products.
- Admins can view all products and stock movements, and edit or delete products.
- Product and stock movement rows record their creator.
- Stock-in/stock-out operations use database transactions and row locking.
- Low-stock warnings, PDO prepared statements, HTML escaping and CSRF protection.

## Setup
1. Import schema.sql into MySQL.
2. Set DB_HOST, DB_NAME, DB_USER and DB_PASS environment variables.
3. Enable PHP PDO MySQL and mbstring extensions.
4. Configure your PHP server document root to this project's public/ folder.
5. Register your first account, then promote it to admin using a trusted database account:
   `UPDATE users SET role = 'admin' WHERE email = 'your-email@example.com';`
6. Log out and log back in so the admin role is refreshed in the session.

## Existing database migration
Back up your database first, then run migration-user-ownership.sql. Existing products and stock movement rows are assigned NULL creator because their original creators cannot be determined. Admins can still view these legacy rows; staff will see only products they create after ownership tracking is enabled.

## Search, filters and pagination
- Search products by SKU or product name.
- Filter products and recent stock movements by creation date (From/To).
- Product results show 10 records per page, retaining active filters when navigating.
- Staff ownership restrictions remain active; admins can search all products.

## Two-factor authentication (2FA)
- Users can enable an authenticator app from `public/two-factor.php` after signing in.
- Uses time-based one-time passwords (TOTP, RFC 6238), compatible with common authenticator apps.
- Authenticator secrets are encrypted at rest with AES-256-GCM. Set `TWO_FACTOR_ENCRYPTION_KEY` to a base64-encoded 32-byte key generated with `php -r 'echo base64_encode(random_bytes(32)), PHP_EOL;'`.
- Apply `migration-two-factor-auth.sql` to an existing database after taking a backup; fresh installs use the updated `schema.sql`.
- Login requires the authenticator code when 2FA is enabled. The challenge expires after five minutes and allows up to five attempts.
- Keep the encryption key backed up securely. Losing it prevents decryption of enrolled authenticator secrets; users will need an administrator-assisted recovery process.

## Email verification
- New registrations create staff accounts that cannot sign in until their email address is verified.
- Verification links use random tokens; only SHA-256 token hashes are stored. Links expire after 24 hours and are single-use.
- Users can request another link from `resend-verification.php`; requests are limited to three per email/IP pair per hour and responses do not reveal whether an account exists.
- For an existing database, back it up and run `migration-email-verification.sql`. Existing accounts are marked verified by the migration so current users keep access.
- For a new database, import the updated `schema.sql`.

## Password reset
- Apply `migration-password-reset.sql` to an existing database; new installations include the table in `schema.sql`.
- Set `APP_BASE_URL` to the public URL of this app's `public/` directory and `RESET_FROM_EMAIL` to a verified sender address.
- Configure the server's PHP mail transport before enabling password reset in production. Requests always show a generic response; unknown accounts are not disclosed.
- Reset tokens are random, stored only as SHA-256 hashes, expire after 30 minutes, and are single-use. Requests are limited to three per email/IP pair per hour.

## Tests
GitHub Actions runs PHP syntax checks, authentication helper tests, MySQL database integration tests, and HTTP security tests. Run the workflow on your branch and review its result before merging.

For deployment hardening, HTTPS, backups and a post-deployment smoke test, see the repository's [Deployment and Security Checklist](../DEPLOYMENT.md).
