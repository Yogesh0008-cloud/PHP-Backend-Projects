# Inventory Management System
Core PHP + MySQL application for products and stock tracking.

## Features
- Create, list, edit and delete products.
- Stock-in and stock-out recording.
- Stock quantity update and movement history saved in a database transaction.
- Prevents stock-out below zero and shows low-stock warnings.
- PDO prepared statements, HTML escaping and CSRF tokens.

## Setup
1. Import schema.sql into MySQL.
2. Set DB_HOST, DB_NAME, DB_USER and DB_PASS environment variables.
3. Enable PHP PDO MySQL and mbstring extensions.
4. Configure your PHP server document root to this project's public/ folder.

This is a learning project; authentication, roles, integration tests and deployment hardening remain future work.


## Authentication

- Register an account and sign in before accessing student/product records.
- Passwords are stored using PHP password_hash() and checked with password_verify().
- Login regenerates the session ID; logout clears the session.
- Import the updated schema.sql to create the users table. For an existing database, run the CREATE TABLE users statement from schema.sql.
- Registration is open to anyone who can reach the application. This starter has no admin/staff roles, email verification, password reset, rate limiting or MFA; do not expose it publicly with real data until those controls are added.
