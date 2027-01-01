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
mysql -u root starqe_db < database/migrations/2026_12_25_assistant_knowledge_base.sql
mysql -u root starqe_db < database/migrations/2026_12_25_booking_lifecycle.sql
mysql -u root starqe_db < database/migrations/2026_12_25_kb_variants.sql
mysql -u root starqe_db < database/migrations/2026_12_25_login_lockout.sql
mysql -u root starqe_db < database/migrations/2026_12_25_pasig_manila_station_refresh.sql
mysql -u root starqe_db < database/migrations/2026_12_25_remember_me_tokens.sql
mysql -u root starqe_db < database/migrations/2026_12_26_assistant_chats.sql
mysql -u root starqe_db < database/migrations/2027_01_01_census_population_and_positions.sql
```

`starqe_db.sql` creates the database and seeds it with demo users, sample
stations, and settings. The files in `database/migrations/` build on it, so apply
the ones above, in this order.

Leave out `2026_12_25_station_name_cleanup.sql`. It corrects three rows of the
original database by id, and on a new install those ids are other stations.

## 3. Configure

Edit `config/config.php` if your setup differs from the defaults:

```php
define('DB_HOST', 'localhost');
define('DB_NAME', 'starqe_db');
define('DB_USER', 'root');
define('DB_PASS', '');          // blank for default WAMP
define('APP_FOLDER', 'starqe'); // change if your folder name differs
```

Then load the assistant's help articles:

```bash
php tools/import_kb.php database/seed/EV_Station_Planner_Knowledge_Base.csv
php tools/import_map_kb.php   # Live Map and Urban Planner articles
php tools/expand_kb.php
```

## 4. Log in

The accounts in `starqe_db.sql` arrive locked. Choose a password for them:

```bash
php tools/set_password.php
```

It prints the accounts you can sign in with. **Change or remove them before
any real deployment.**

## 5. Run the checks

```bash
bash tools/check.sh
```

Verifies PHP syntax, the syntax of the **inline** `<script>` blocks inside
the `.php` pages (these never show up in `php -l`, and one bad escape
silently kills a whole page's JavaScript), unescaped interpolation into
`innerHTML`/`bindPopup`, `clean()` leaking into SQL, and form-label
associations. On Windows, point it at your PHP binary if `php` isn't on
PATH:

```bash
PHP_BIN=/c/wamp64/bin/php/php8.2.29/php.exe bash tools/check.sh
```

## Notes

- `assets/uploads/profiles/` is where user-uploaded profile pictures are
  saved at runtime — the web server user needs write access to it.
- No Composer/npm dependencies — Bootstrap, Leaflet, and Chart.js are
  loaded from public CDNs in `includes/header.php` / `includes/footer.php`.
- See `database/migrations/*.sql` for inline notes on what each migration
  changes and why.
- **All migrations are required**, not optional. The application code
  depends on columns they add — `history.meta` (written by every
  `logHistory()` call, so login itself fails without it), and
  `stations.barangay` / `barangay_id` / `geo_point`. Running only
  `starqe_db.sql` leaves a database the app cannot use.
- `config/config.php` has a `DEBUG_MODE` constant at the top. Leave it
  `false` anywhere other than your own machine: with it on, error messages
  (including SQL and file paths) are shown in the response instead of only
  being written to the PHP error log.
