# Money Tracking (FinanceTracker)

A personal finance web app for tracking income and expenses, setting budgets and saving toward goals. Built with PHP and MySQL.

## Features

- Sign up and log in (passwords are hashed, forms use CSRF tokens)
- Dashboard with total balance and this month's income and expenses
- Add and view transactions by category
- Weekly, monthly or yearly budgets
- Savings goals with target amounts and dates

## Tech stack

- PHP (mysqli with prepared statements)
- MySQL / MariaDB
- HTML, CSS, JavaScript

## Project structure

```
api/        JSON endpoints: transactions, categories, budget, goals
assets/     CSS and JavaScript
auth/       login, register, logout
config/     database connection
database/   db.sql (schema and default categories)
includes/   shared header, footer, session and API helpers
index.php   dashboard
```

## Run it locally

1. Install [XAMPP](https://www.apachefriends.org/) (or any PHP + MySQL setup).
2. Copy this folder into `htdocs`, for example `htdocs/money-tracking`.
3. Start Apache and MySQL, then import `database/db.sql` in phpMyAdmin. It creates the `finance_tracker` database.
4. If your MySQL user or password isn't the XAMPP default (`root`, no password), edit `config/database.php`.
5. Open `http://localhost/money-tracking` and register an account.
