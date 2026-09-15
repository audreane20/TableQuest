# TableQuest

**Kiara Bartuccio & Audréane Deschênes**

A bilingual board game café and shop starter using **PHP 8.2+, Slim 4, Twig and PDO**, following the same MVC approach as Clemexique and UBarbershop. The forest-green, gold and ivory theme is based on the team's `Images/Logo.png`. Its original file is preserved; a public copy is used in the header and footer. Product illustrations are placeholders.

## Start locally

```sh
composer install
php -S 127.0.0.1:8085 -t public public/router.php
```

Open **http://127.0.0.1:8085/**. SQLite automatically creates `var/tablequest.sqlite`; enable `pdo_sqlite`. `mbstring` is recommended. The server needs write access to `var/` and PHP's session directory.

### Wampoon on this computer

The CLI php.ini has `/apps` paths that do not resolve from a standalone terminal. These commands use per-command settings without changing Wampoon or the reference projects:

```powershell
& E:\eCommerce\Wampoon\apps\php\php.exe -n -d extension_dir=E:\eCommerce\Wampoon\apps\php\ext -d extension=openssl -d extension=curl -d extension=mbstring -d extension=zip E:\eCommerce\Wampoon\apps\composer\composer.phar install
& E:\eCommerce\Wampoon\apps\php\php.exe -n -d extension_dir=E:\eCommerce\Wampoon\apps\php\ext -d extension=pdo_sqlite -d extension=mbstring -S 127.0.0.1:8085 -t public public/router.php
```

For Apache, set the document root to `TableQuest/public`, enable `mod_rewrite` and `AllowOverride All`. On a Wampoon host serving project subfolders, `/TableQuest/public/` should work; the app detects its base path. The root `.htaccess` redirects to `public/` and blocks private files. Never expose the project root if the server ignores `.htaccess`.

### Optional MySQL

1. Import `db/schema.mysql.sql`; it creates a separate `tablequest` database.
2. Copy `config.example.php` to `config.local.php`.
3. Set `dsn` to `mysql:host=127.0.0.1;dbname=tablequest;charset=utf8mb4` and enter your database credentials.
4. Enable `pdo_mysql` in the serving PHP runtime.

SQLite is the tested default. The MySQL schema is provided but has not been tested against a running MySQL server. Switching databases does not migrate SQLite reservations.

## Working features

- EN/FR interface, responsive pages and persistent language selection.
- Six sample games, details, CAD prices in integer cents, stock and per-location libraries.
- Search by title; filter by genre, location and stock; sort by name or price.
- Session cart with quantity updates, removal, subtotal and stock validation.
- Session wishlist.
- Three fictional locations and bilingual sample menus.
- Database-backed reservations, availability, confirmation number, history and cancellation.
- Transactional slot allocation, unique slot keys, owner-scoped cancellation, CSRF validation and escaped templates.

Prototype booking rules: five indoor tables per location; two patio tables where offered; each table seats 1–6 guests. Daily opening hours are 12:00–22:00. Fixed two-hour slots start at 12:00, 14:00, 16:00, 18:00 and 20:00, up to 90 days ahead. Cancellation releases capacity.

## Not connected yet

This starter does not accept real purchases or restaurant reservations. Games, locations and menus are sample data in code. Cart/wishlist belong to the session and do not reserve inventory. Reservations persist in the database but require the creating browser session to access them. Use fictional contact details for testing.

Accounts, reservation editing, admin management, live weather, email, checkout, taxes/shipping and real inventory are future work. Contact/policy pages explicitly explain their unfinished status. See `docs/ROADMAP.md`.

## Structure

```text
public/                 Entry point, router, CSS, JS, logo and SVG illustration
src/Controller/         Page rendering and form actions
src/Model/              Catalogue, PDO connection and reservation persistence
src/translations/       English / French dictionaries
templates/              Twig layout, pages and shared game cards
db/                     SQLite and MySQL schemas
var/                    Private runtime data (ignored)
tests/                  Isolated in-memory checks
docs/                   Development roadmap
```

## Tests

Run `composer test` with a configured PHP installation, or:

```powershell
& E:\eCommerce\Wampoon\apps\php\php.exe -n -d extension_dir=E:\eCommerce\Wampoon\apps\php\ext -d extension=pdo_sqlite -d extension=mbstring tests/run.php
```

Tests use an in-memory database and do not change sample reservations. They cover capacity, simulated insert conflicts, cancellation, ownership, dates, patio rules, CSRF, cart quantities, stock, wishlist, EN/FR rendering, filters and escaping.
