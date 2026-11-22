# STARQE — Setup

EV charging station locator & booking platform. Plain PHP (no framework, no
build step) + MySQL. Requires PHP 8+, MySQL/MariaDB, and Apache with
`mod_rewrite` not required (no clean-URL routing is used).

## 1. Copy the files

Place this folder in your web server's document root, e.g. for WAMP:
`C:\wamp64\www\starqe`

## 2. Create the database

In phpMyAdmin (or the `mysql` CLI), run, in this order:

```bash
mysql -u root < database/starqe_db.sql
mysql -u root starqe_db < database/migrations/2026_08_16_add_indexes.sql
mysql -u root starqe_db < database/migrations/2026_08_16_luzon_station_update.sql
mysql -u root starqe_db < database/migrations/2026_10_20_barangay_and_geospatial.sql
mysql -u root starqe_db < database/migrations/2026_10_20_barangays_reference_and_audit.sql
mysql -u root starqe_db < database/migrations/2026_11_22_barangay_centroids_and_assignment.sql
```

`starqe_db.sql` creates the database and seeds it with demo users, sample
stations, and settings. The two files in `database/migrations/` are
additive updates layered on top (index performance tuning, and a Luzon EV
station data refresh) — apply them in filename order after the base seed.

## 3. Configure

Edit `config/config.php` if your setup differs from the defaults:

```php
define('DB_HOST', 'localhost');
define('DB_NAME', 'starqe_db');
define('DB_USER', 'root');
define('DB_PASS', '');          // blank for default WAMP
define('APP_FOLDER', 'starqe'); // change if your folder name differs
```

## 4. Log in

Demo accounts (seeded by `starqe_db.sql`, password `password` for both):

| Role  | Email              |
|-------|--------------------|
| Admin | admin@starqe.ph    |
| User  | juan@example.com   |

**Change or remove these before any real deployment.**

## Notes

- `assets/uploads/profiles/` is where user-uploaded profile pictures are
  saved at runtime — the web server user needs write access to it.
- No Composer/npm dependencies — Bootstrap, Leaflet, and Chart.js are
  loaded from public CDNs in `includes/header.php` / `includes/footer.php`.
- See `database/migrations/*.sql` for inline notes on what each migration
  changes and why.
- Two empty, oddly-named folders (`{admin,api,config,...}`) sit at the
  project root — leftovers from a broken `mkdir -p {a,b,c}`-style command
  run before this repo's history starts (Windows shells don't expand
  braces the way bash does). Harmless; safe to delete if they bother you.
