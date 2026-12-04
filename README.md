# RetailPulse — Sales Analytics & BI Dashboard

A full-stack sales analysis and business-intelligence dashboard built with **PHP 8, MySQL, Bootstrap 5, and Chart.js**. It records what was sold and reports on it — it is deliberately **not** an inventory system and never touches stock levels.

> **Portfolio demo.** All branches, products, users, targets, and sales in `database/seed.sql` are fictional and generated for demonstration. No employer, customer, or production data is included.

## Screenshots

![Dashboard with KPIs, branch ranking, and trend charts](docs/screenshots/dashboard.png)

| Reports | Analytics |
|---|---|
| ![Sales summary report with charts and export controls](docs/screenshots/reports.png) | ![Branch analytics with ranked performance](docs/screenshots/analytics.png) |

![Sales list with filters and pagination](docs/screenshots/sales.png)

## Demo accounts

| Role | Username | Password |
|---|---|---|
| Admin | `admin` | `admin123` |
| Manager | `manager` | `manager123` |
| Sales Clerk | `clerk` | `clerk123` |

Change these credentials before deploying anywhere public.

## Features

- **Authentication and roles** — Admin, Manager, and Sales Clerk permissions.
- **Dashboard** — revenue, units, transaction counts, targets, and trend charts.
- **Sales entry and management** — create, edit, view, print, and delete sales with multiple line items.
- **Reports** — summary, branch, product, category, and trend reports with CSV/Excel/print-to-PDF export.
- **Analytics** — branch, product, category, and trend analysis with click-through drill-down.
- **Branch and category management** — CRUD screens with status handling.
- **Automatic alerts** — flags branch, product, and category declines.
- **Backup and restore** — database backup history and restore workflow.
- **Company settings** — name, logo, currency, address, and contact details.
- **Activity log** — audit trail of user actions.

## Tech stack

| Layer | Technology |
|---|---|
| Backend | PHP 8+ (PDO MySQL) |
| Database | MySQL 5.7+ / MariaDB 10.3+ |
| Frontend | Bootstrap 5, Chart.js, vanilla JavaScript |
| Exports | Native CSV, Excel-compatible HTML tables, browser print-to-PDF |

No Composer packages are required.

## Project structure

```
retailpulse-sales-analytics/
├── app/
│   ├── config/          # database, app config
│   ├── core/            # auth, database, helpers
│   ├── includes/        # layout, sidebar, header
│   ├── models/          # data access
│   └── services/        # calculators, rankings, alerts, backups
├── database/
│   ├── schema.sql       # 11-table schema
│   └── seed.sql         # synthetic demo data
├── public/              # web root
│   ├── assets/          # CSS, JS, fonts
│   ├── sales/           # sales screens
│   ├── reports/         # report screens
│   ├── analytics/       # analytics screens
│   ├── branches/        # branch management
│   ├── categories/      # category management
│   ├── alerts/          # alert list
│   ├── settings/        # company, system, users, backup
│   └── api/             # JSON endpoints for charts and drill-down
└── storage/             # runtime backups, exports, logs (git-ignored)
```

## Setup

### 1. Create the database

```bash
mysql -u root -p -e "CREATE DATABASE IF NOT EXISTS sales_analysis_db"
mysql -u root -p sales_analysis_db < database/schema.sql
mysql -u root -p sales_analysis_db < database/seed.sql
```

### 2. Configure the app

Edit `app/config/database.php` if your MySQL credentials differ from the defaults, or set the `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, and `DB_PASS` environment variables.

Edit `app/config/config.php` and set `BASE_URL` to the URL where `public/` is served, e.g.:

```php
define('BASE_URL', 'http://localhost/retailpulse-sales-analytics/public');
```

### 3. Serve the app

Point your web server's document root at `public/`. For local testing:

```bash
cd public
php -S localhost:8000
```

Then open `http://localhost:8000/login.php` and sign in with one of the demo accounts above.

## Feature map

| Section | Where it lives |
|---|---|
| Authentication, roles | `public/login.php`, `public/users/`, `app/core/Auth.php` |
| Dashboard, KPIs, charts | `public/dashboard.php` |
| Sales entry | `public/sales/new.php`, `public/sales/edit.php` |
| Sales list and detail | `public/sales/list.php`, `view.php`, `print.php`, `delete.php` |
| Reports | `public/reports/summary.php`, `branch.php`, `product.php`, `category.php`, `trend.php`, `export.php` |
| Analytics | `public/analytics/branch.php`, `product.php`, `category.php`, `trends.php` |
| Drill-down | `public/api/drilldown_*.php`, `public/assets/js/drilldown.js` |
| Branch management | `public/branches/` |
| Category management | `public/categories/` |
| Alerts | `app/services/AlertEngine.php`, `public/alerts/list.php` |
| Backup and restore | `public/settings/backup.php`, `public/settings/restore.php` |
| Settings | `public/settings/company.php`, `public/settings/system.php` |
| Automatic calculations | `app/services/SalesCalculator.php`, `app/services/RankingService.php` |

## Roles

- **Sales Clerk** — add sales, view reports
- **Manager** — clerk permissions plus edit/delete sales and manage branches/categories
- **Admin** — everything, including users, settings, backup, and restore

## Notes and deliberate simplifications

- The currency symbol is a constant in `app/config/config.php` for simplicity; the currency code in Company Settings is display-only.
- The light/dark theme is stored in a cookie.
- Product-decline alerts use a CRC32 hash of the item number because the alerts table's `reference_id` is an integer.
- Average/highest/lowest sale values refer to the whole transaction, even when a report is filtered to one product, category, or branch. Revenue, units, and transaction counts are correctly scoped to the filter.

## Data and privacy

This repository is a sanitized portfolio version of a sales-reporting project. It contains **only synthetic data** generated for demonstration. It does not include production backups, customer records, employer branding, or real company information.

## Status

Portfolio project — actively being polished. Screenshots are included above; a hosted demo link will be added.
