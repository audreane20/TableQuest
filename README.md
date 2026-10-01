# TableQuest
TableQuest is a bilingual restaurant booking and online board game store
platform inspired by board game cafés such as Randolph. Customers can reserve
tables, view restaurant locations and menus, find games available at specific
locations, and purchase board games online.

Users will have accounts for managing reservations, orders, addresses, and
wishlists. Administrators will be able to manage games, inventory, restaurant
locations, menus, reservations, customer orders, promotions, reviews, blog, and website policies, and add games.

## Main Features

- English and French support
- Restaurant table reservations
- Number of guests, date, and available time selection
- Indoor or outdoor seating
- Reservation conflict and double-booking prevention
- Weather information for outdoor reservations
- Restaurant locations, opening hours, menus, and directions
- Searchable and filterable board game catalogue
- Games available at specific restaurant locations
- Shopping cart and checkout
- Order history and tracking
- Reservation history
- Customer wishlists
- Game reviews
- Administrative management tools

## Team Members

- Kiara Bartuccio — Front-end, Back-end, restaurant part, menu API
- Audréane Deschênes — Front-end, Back-end, board game part, order API
- Both team members — API planning, documentation, testing, database

## Tech Stack

- Database sql
- OpenAPI 3.0
- Swagger Editor
- Git
- GitHub
- HTML
- CSS
- JavaScript

## API Documentation

The TableQuest API is documented using the OpenAPI 3.0 specification.

[View the TableQuest OpenAPI specification](docs/openapi.yaml)

## Main API Resources

- Games
- Restaurant locations
- Reservations
- Orders
- Users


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

1. In phpMyAdmin, import `db/tablequest-phpmyadmin.sql`. This is the single schema: it creates and selects `tablequest`, then creates all reservation, account, cart, favorite and email-security tables without deleting existing data. The SQLite connection automatically adapts this same file for local use.
2. Copy `config.example.php` to `config.local.php`.
3. Set `dsn` to `mysql:host=127.0.0.1;dbname=tablequest;charset=utf8mb4` and enter your database credentials.
4. Enable `pdo_mysql` in the serving PHP runtime.

SQLite remains the default when `config.local.php` does not set a database DSN. The Wampoon installation can use MySQL with `pdo_mysql` enabled. Switching the DSN alone does not migrate SQLite data; `bin/migrate-sqlite-to-mysql.php` copies an existing SQLite database into an empty imported MySQL schema when `TABLEQUEST_MYSQL_DSN`, `TABLEQUEST_MYSQL_USER` and `TABLEQUEST_MYSQL_PASSWORD` are set. Back up `var/tablequest.sqlite` before running it.

## Working features

- EN/FR interface, responsive pages and persistent language selection.
- Account registration, login, logout and profile editing, with hashed passwords and login attempt limits. Accounts and reservations can each store an optional phone number.
- Six sample games, details, CAD prices in integer cents, stock and per-location libraries.
- Search by title; filter by genre, location and stock; sort by name or price.
- Account-saved cart with quantity updates, removal, subtotal and stock validation.
- Account-saved wishlist.
- Three fictional locations and bilingual sample menus.
- Database-backed reservations, availability, confirmation number, history and cancellation.
- Transactional slot allocation, unique slot keys, owner-scoped cancellation, CSRF validation and escaped templates.

Prototype booking rules: five indoor tables per location; two patio tables where offered; each table seats 1–6 guests. Sample hours are Monday–Thursday and Sunday 12:00–22:00, Friday–Saturday 12:00–23:00. Fixed two-hour slots start at 12:00, 14:00, 16:00, 18:00 and 20:00, up to 90 days ahead. Guests can request a quieter table, window, or seat near the game library; these preferences are recorded in special requests and are not guaranteed. Cancellation releases capacity.

## Not connected yet

This starter does not accept real purchases or restaurant reservations. Games, locations and menus are sample data in code. Cart/wishlist are saved to the account and do not reserve inventory. Login is required for reservations, cart and favorites, including direct POST requests. Existing guest reservations from earlier versions can still be attached on login. Use fictional contact details for sample bookings.

Verification and password-reset flows are implemented; Gmail delivery needs private SMTP credentials. Account holders can edit their contact details, and admins can edit customer contact details and reservations. Live weather, booking/order emails, checkout, taxes/shipping and real inventory are future work. Contact/policy pages explicitly explain their unfinished status. See `docs/ROADMAP.md`.

## Accounts

### Saved carts and favorites update

SQLite adds `cart_items` and `favorites` automatically. For an existing MySQL database, reimport `db/tablequest-phpmyadmin.sql` containing all tables. It uses `CREATE TABLE IF NOT EXISTS` and preserves existing rows. The active database is selected by the `dsn` in `config.local.php`, if present.

Guests can browse games and menus. Cart/favorite buttons redirect guests to login; after login they return to the selected game to choose the action. Booking redirects back to the reservation form. No mutation is replayed automatically after login. Server-side checks protect cart, wishlist, booking and cancellation actions as well as private pages. User IDs always come from the verified session, never form fields.

Open `/login` or click **Log in** in the header, then choose **Create account**. Registration signs you in automatically. Passwords must be at least 8 characters and include an uppercase letter, a lowercase letter and a number; the bcrypt-backed `PASSWORD_DEFAULT` currently limits them to 72 bytes. They are hashed and never echoed into forms or stored in session data. Login rotates the session ID and CSRF token. Logout clears the browser session while preserving the language preference; saved cart items, favorites and reservations remain in the database.

SQLite adds the account tables automatically without changing existing bookings. User IDs resolve through the database on every request; a private account ownership token connects the existing reservation schema to accounts. Only bookings owned by the current guest session are attached at login, never bookings matched by an unverified email address. Logged-in reservations are accessible across browser sessions. Cart/wishlist persist across logins. The account page displays saved games, cart quantities and upcoming reservations. Existing session items are imported once on sign-in or the next authenticated request.

The account page lets signed-in users update their name, email and optional phone number. A changed email needs verification again. The booking form copies the current account phone number into an editable reservation phone field; later account changes do not alter past reservations. Existing SQLite and MySQL databases gain blank phone columns automatically on connection, preserving current records.

Registration, login and email-link requests share database-backed limits of 10 attempts per normalized email and 30 per IP in a rolling 15-minute window. Attempts include successes; requests beyond either threshold return HTTP 429. The app uses the direct client IP, not untrusted forwarding headers. Configure a trusted-proxy strategy if deploying behind a proxy. See `docs/EMAIL_SETUP.md` to connect Gmail and use verification/password-reset emails.

## Structure

```text
public/                 Entry point, router, CSS, JS, logo and SVG illustration
src/Controller/         Page rendering and form actions
src/Model/              Catalogue, PDO connection and reservation persistence
src/translations/       English / French dictionaries
templates/              Twig layout, pages and shared game cards
db/                     Single SQL schema (MySQL import, automatically adapted for SQLite)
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







TODO:

- Change requirements for password
- Add game pictures
- Check on admin side
- Looks like cart icon is a square?
- Complete these page: 
    - About us
    - FAQs
    - Policies
    - Contact
- Add proper opening hours
- Make sure that when you book you can choose your preferences for where you sit
- Maybe add pictures for the food/menu
- Add more in menu, ex: Alcoholic drinks with their name and contents
- Create an error 404 page
