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
