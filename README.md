# PHP Backend Projects

A portfolio repository containing two independent Core PHP and MySQL applications.

## Projects

- **Student Management System:** student record CRUD, server-side validation, duplicate-email protection, CSRF tokens and PDO prepared statements.
- **Inventory Management System:** product CRUD, stock-in/stock-out transactions, low-stock monitoring and stock movement history.

## Requirements

PHP 8.1+, MySQL 8+, PDO MySQL and mbstring extensions.

## Setup

Each project contains its own README, SQL schema, database configuration and public entry point. Set DB_HOST, DB_NAME, DB_USER and DB_PASS environment variables, import the matching schema.sql, and serve that project's public/ folder as the web root.

GitHub Actions runs PHP syntax checks. This checks syntax only; browser testing and database integration tests are still required. These are portfolio learning projects, not production-ready applications.
