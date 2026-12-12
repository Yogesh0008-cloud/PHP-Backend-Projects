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


## Roles and permissions

- New registrations receive the staff role automatically.
- Staff can create and view records; only admins can edit or delete records.
- To promote an account to admin, first register it, then run this SQL using a trusted database administrator account:

```sql
UPDATE users SET role = 'admin' WHERE email = 'your-admin-email@example.com';
```

For an existing database created before this role upgrade, run:

```sql
ALTER TABLE users ADD COLUMN role ENUM('admin','staff') NOT NULL DEFAULT 'staff';
```

Log out and log back in after changing a user's role. The current app uses a role shared within each separate project database; it does not yet provide a role-management screen or per-user ownership of records.
