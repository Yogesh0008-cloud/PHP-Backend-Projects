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

## Tests
GitHub Actions runs PHP syntax checks, authentication helper tests, MySQL database integration tests, and HTTP security tests. Run the workflow on your branch and review its result before merging.

For deployment hardening, HTTPS, backups and a post-deployment smoke test, see the repository's [Deployment and Security Checklist](../DEPLOYMENT.md).
