# Money Tracking (FinanceTracker)

A personal finance web app for tracking income and expenses, setting budgets per category, and saving toward goals. Built with PHP and MySQL, without frameworks.

| Light | Dark |
|---|---|
| ![Dashboard, light theme](docs/screenshots/dashboard-light.png) | ![Dashboard, dark theme](docs/screenshots/dashboard-dark.png) |

## Features

- **Transactions:** add, edit and delete income and expenses. Categories are split into income and expense types.
- **Filters and paging:** filter by month, type and category, and load 20 at a time. The list keeps your place after you edit or delete something.
- **Budgets:** weekly, monthly or yearly budgets, for all expenses or for one category. The end date is worked out from the period. A progress bar turns amber at 80% and red when you go over.
- **Savings goals:** put money aside for a goal and track progress to the target date. Savings lower your balance but don't count as spending or use up a budget.
- **Charts:** this month's spending by category, plus income, expenses and savings for the last 6 months, with a table view of the same numbers.
- **CSV export:** download all transactions, or one month's, to open in Excel or Google Sheets.
- **Currency:** each user picks a currency (EGP, USD, EUR, GBP, SAR, AED, KWD, QAR).

- **Light and dark themes:** switch from the header; the choice is remembered, and the first visit follows your device setting. Every text colour meets WCAG AA contrast in both themes.
- **Search:** find transactions by description or goal name; the CSV export follows the same filters.

![Adding a transaction](docs/screenshots/add-transaction.png)

## Security

- Passwords hashed with `password_hash()` (bcrypt); at least 8 characters
- Login lockout: 5 failed attempts per email (or 20 per IP address) locks login for 15 minutes
- CSRF tokens on every form and every API call that changes data, including logout
- Prepared statements for every query, and every query is limited to the logged-in user's data
- Output escaped against XSS; session ID regenerated at login; `HttpOnly` and `SameSite` session cookies
- CSV export protected against spreadsheet formula injection
- Database password kept out of Git (`config/config.php` is ignored)

## Tech stack

- PHP 8 (mysqli)
- MySQL / MariaDB
- HTML, CSS and plain JavaScript, with [Chart.js](https://www.chartjs.org/) for charts

## Project structure

```
api/          JSON endpoints: transactions, budget, goals, categories, settings, export (CSV)
assets/       CSS (theme.css holds both colour themes) and JavaScript
auth/         login, register, logout
config/       database connection and settings (config.example.php)
database/     db.sql (fresh install) and upgrade_v2.sql (upgrade an older database)
docs/         screenshots
includes/     shared header, footer, session, API and filter helpers
index.php     dashboard
```

## Run it locally

1. Install [XAMPP](https://www.apachefriends.org/) (or any PHP 8 + MySQL setup).
2. Copy this folder into `htdocs`, for example `htdocs/money-tracking`.
3. Start Apache and MySQL, then import `database/db.sql` in phpMyAdmin. It creates the `finance_tracker` database.
4. If your MySQL user or password isn't the XAMPP default (`root`, no password), copy `config/config.example.php` to `config/config.php` and edit it.
5. Open `http://localhost/money-tracking` and register an account.

### Upgrading from the first version

If you already have a `finance_tracker` database from the first version, don't import `db.sql`. Back it up (phpMyAdmin > Export), then run `database/upgrade_v2.sql` once. It keeps your data and turns old goal contributions into savings.

## Accessibility

- Labels linked to every form field; keyboard focus stays inside open pop-ups and returns to the button that opened them
- Pop-ups close with Escape; confirmations use an accessible dialog instead of the browser's `confirm()`
- Status messages (saved, deleted, errors) are announced to screen readers
- Charts have a table view with the same numbers
