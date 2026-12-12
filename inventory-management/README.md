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
