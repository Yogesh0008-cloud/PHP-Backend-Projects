# Student Management System
Core PHP + MySQL CRUD application for student records.

## Features
- Create, list, edit and delete students.
- Server-side name, email and phone validation.
- Duplicate email protection using a unique database constraint.
- PDO prepared statements and HTML output escaping.
- Session-based CSRF tokens and POST/Redirect/GET.

## Setup
1. Import schema.sql into MySQL.
2. Set DB_HOST, DB_NAME, DB_USER and DB_PASS environment variables.
3. Enable PHP PDO MySQL and mbstring extensions.
4. Configure your PHP server document root to this project's public/ folder.

This is a learning project. Authentication, roles, automated integration tests and deployment hardening are not yet included. Use fictional data only.


## Authentication

- Register an account and sign in before accessing student/product records.
- Passwords are stored using PHP password_hash() and checked with password_verify().
- Login regenerates the session ID; logout clears the session.
- Import the updated schema.sql to create the users table. For an existing database, run the CREATE TABLE users statement from schema.sql.
- Registration is open to anyone who can reach the application. This starter has no admin/staff roles, email verification, password reset, rate limiting or MFA; do not expose it publicly with real data until those controls are added.
