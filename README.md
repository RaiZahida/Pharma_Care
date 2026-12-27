# Pharmacy Inventory and Sales System
[![CI](https://github.com/RaiZahida/Pharma_Care/actions/workflows/ci.yml/badge.svg)](https://github.com/RaiZahida/Pharma_Care/actions/workflows/ci.yml)

**Live app:** https://pharmacare-production-90ef8f87.up.railway.app
A PHP and MySQL/MariaDB system for a small pharmacy: medicine batches and expiry dates, point of sale, receipts, stock alerts and sales reports.

![Dashboard with a 7-day sales chart, low stock and expiring batches](docs/screenshots/dashboard.png)

## Features

- **Point of sale:** barcode entry, search as you type, quick cash buttons and live change
- **First expiry, first out:** the batch that expires first is sold first, and expired batches are never sold
- **Prescription checks:** Rx medicines need a prescription reference
- **Dashboard:** sales for 7 days, a month, 3 months or a year, with low stock and expiry warnings
- **Notifications:** a bell on every page names the expired, out-of-stock, low-stock and expiring medicines, with today's sales. Administrators also see profit and accounts waiting for approval. The red number counts only alerts you have not opened yet
- **Receipts and voids:** printable receipts; voiding a sale returns its items to stock
- **Reports:** sales, discounts, gross profit and CSV export
- **Daily briefing:** a PDF of yesterday's sales, low stock and expiring medicines, emailed at 9 AM
- **Accounts:** administrator and cashier roles, sign up with administrator approval, and password reset by email

Notification read state is kept in the signed-in user's PHP session, not in the database. It is limited to that session and browser: it is cleared when you sign out or the session expires, and it does not sync across devices or separate browser sessions. Session expiry is controlled by your PHP session configuration; multi-server deployments need shared PHP session storage for consistent state.

## Screenshots

| Point of sale | Receipt |
| --- | --- |
| ![Point of sale with two items in the cart](docs/screenshots/point-of-sale.png) | ![Printable sales receipt](docs/screenshots/receipt.png) |

| Medicines | Inventory by batch |
| --- | --- |
| ![Medicine list with stock status](docs/screenshots/medicines.png) | ![Batches ordered by expiry date](docs/screenshots/inventory.png) |

| Sales report | Suppliers and categories |
| --- | --- |
| ![Sales report with top medicines and daily sales](docs/screenshots/reports.png) | ![Supplier and category lists with forms](docs/screenshots/suppliers.png) |

| Daily briefing PDF | My account |
| --- | --- |
| ![First page of the daily briefing PDF](docs/screenshots/daily-briefing.png) | ![Account page with the daily briefing setting](docs/screenshots/account.png) |

| Notifications |
| --- |
| ![Notification panel naming expired and low stock medicines](docs/screenshots/notifications.png) |

| Users | Sign in |
| --- | --- |
| ![Users page with an account waiting for approval](docs/screenshots/users.png) | ![Sign in page](docs/screenshots/login.png) |

The screenshots show the sample data in `database/database.sql`.

## Run with Docker

You need Docker with Docker Compose.

```
cp .env.example .env
docker compose up --build
```

Change the values in `.env` before the first start. Then open:

- **App:** http://localhost:8080
- **Test inbox:** http://localhost:8025 (Mailpit catches every email the app sends, including password reset links)

The sample database loads the first time. Docker keeps its own database, separate from any MySQL on your computer.

| Task | Command |
| --- | --- |
| Stop | `docker compose down` |
| Stop and **delete the Docker database** | `docker compose down --volumes` |

The database password is set on the first start. Changing `DB_PASS` later needs a new database, or a manual password change in MariaDB.

## Run without Docker

You need PHP 8.0 or newer with `pdo_mysql` and `mbstring`, and MySQL 8.0.16+ or MariaDB 10.4+.

1. Import `database/database.sql`. **This deletes and recreates the tables in `pharmacy_db`**, so use it only for a new installation. To keep existing data, run only the `database/upgrade_*.sql` files you are missing.
2. Copy `config.local.example.php` to `config.local.php`. Set `APP_SECURITY_KEY`, your database login, and `APP_BASE_URL`. To generate a key:

   ```
   php -r "echo bin2hex(random_bytes(32));"
   ```

3. Start the app, then open http://localhost:8000

   ```
   php -S localhost:8000
   ```

With XAMPP, put the folder in `htdocs` and open http://localhost/pharmacy-inventory-system/ instead.

`config.local.php` and `.env` hold private settings and are ignored by Git.

## Daily briefing

Each person turns it on in **My account**, after adding an email address. **Send briefing now** emails it to you straight away, and the PDF can be downloaded there at any time.

With Docker, the `briefing` service sends it, as long as Docker is running. Without Docker, add this line with `crontab -e`, using your own folder path:

```
*/5 * * * * cd /path/to/pharmacy-inventory-system && php scripts/send_daily_briefing.php >> /tmp/pharmacy-briefing.log 2>&1
```

The script runs every 5 minutes, but sends only once per person per day, from 9 AM. If the computer was off at 9, it sends when the computer is back on. Change the time with `BRIEFING_TIME` in `config.php`.

To test it at any time:

```
php scripts/send_daily_briefing.php --pdf=briefing.pdf
php scripts/send_daily_briefing.php --now
```

The first saves the PDF without sending. The second sends it now to everyone who turned it on. Real email needs the SMTP settings in [docs/email-setup.txt](docs/email-setup.txt). On an older database, run `database/upgrade_daily_briefing.sql` once.

## Project structure

| Folder or file | What is in it |
| --- | --- |
| `index.php` | Dashboard |
| `auth/` | Sign in, sign up, password reset, my account, users |
| `sales/` | Point of sale, sales list, receipt |
| `stock/` | Medicines, batches, stock in, suppliers |
| `reports/` | Sales report and briefing download |
| `includes/` | Shared code, one file per job: database, access checks, stock, sales, email, briefing, layout |
| `scripts/` | The daily briefing sender |
| `assets/` | Styles and page scripts |
| `database/` | Full database and upgrades for older ones |
| `lib/fpdf/` | FPDF library that draws the PDF |
| `docker/`, `tests/`, `docs/` | Container settings, tests, email guide and screenshots |

## Demo logins

| Role | Username | Password |
| --- | --- | --- |
| Administrator | `admin` | `admin123` |
| Cashier | `cashier` | `cashier123` |

These are for sample data only. **Change both passwords in My account before putting the app online.**

## Security

- **New accounts wait for approval.** An administrator approves or rejects them in **Users**, and can turn accounts off there.
- **Wrong passwords are limited.** After 5 for one account from one place, sign-in is refused for 15 minutes.
- **Changing a password or turning an account off** signs that person out on every device.
- Passwords are stored as bcrypt hashes, forms carry a one-time token, and database queries use prepared statements.

On an older database, run `database/upgrade_security.sql` once. It keeps all data.

## Tests

The unit tests rebuild their own database. Create an empty one named `pharmacy_test` that your database user can access, then:

```
php tests/logic_test.php
```

The app tests add and change data. Run them against a fresh `database/database.sql`, with the app running:

```
python3 tests/test_app.py http://localhost:8080
```

## CI and security scans

[`.github/workflows/ci.yml`](.github/workflows/ci.yml) runs on every push and pull request, and once a week:

| Check | What it does |
| --- | --- |
| PHP checks | Finds syntax errors and runs the 38 unit tests with MariaDB |
| Docker | Builds the app, starts it, runs the 87 app tests and checks that private files are not public |
| Gitleaks | Looks for passwords and keys in the whole Git history |
| Trivy | Checks the Docker setup, and fails on High or Critical vulnerabilities in the app image that have a fix |

Dependabot suggests weekly updates for GitHub Actions and Docker images.
## Deployment

The app runs on Railway, built from the `Dockerfile`, with a private MySQL database. After each merge to `main`, Railway waits for CI to pass and then deploys the new version. Passwords and keys are stored in Railway's variables, not in the code.

The demo logins do not work on the live app. Password reset and briefing emails are not set up there yet.

## Settings

Pharmacy name, address, currency, time zone, near-expiry days and discount rate are in `config.php`. The discount applies to the whole sale; to change how it works, edit `compute_totals()` in `includes/functions.php`.

Free to use for learning, school projects and as a starting point for your own system.
