# TableQuest

**Kiara Bartuccio & Audréane Deschênes**

**Sharing games and stock:** [Team catalogue import instructions](docs/CATALOG-SHARING.md).

**Website game administration:** Use `/admin?tab=games` for API-backed filtering, sorting, pagination, full game editing, photos and stock updates. [Schema upgrade and workflow](docs/SCHEMA.md).

**Build 3:** [Manifest and honest status](docs/BUILD3-MANIFEST.md), [reproduction/deployment record](docs/BUILD3-RELEASE.md), [QA and shared-file handoff](docs/BUILD3-QA.md).

**Build 2:** [Start here: setup, branch, seven requirements and exact demo](docs/BUILD2-WALKTHROUGH.md). [Manifest and remaining work](docs/BUILD2-MANIFEST.md).

**Build 1:** [Guide and verified results](docs/BUILD1-GUIDE.md). 

TableQuest is a bilingual restaurant booking and online board game store
platform inspired by board game cafés such as Randolph. Customers can reserve
tables, view restaurant locations and menus, find games available at specific
locations, and purchase board games online.

Users will have accounts for managing reservations, orders, addresses, and
wishlists. Administrators will be able to manage games, inventory, restaurant
locations, menus, reservations, customer orders, promotions, reviews, blog, and website policies, and add games.

## Product scope (implemented and planned features)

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

## Finding the code

See [PROJECT-MAP.md](docs/PROJECT-MAP.md) for the folder layout, the main request flows and where to make common changes.

## Tech Stack

- Database sql
- OpenAPI 3.0
- Swagger Editor
- Git
- GitHub
- HTML
- CSS
- JavaScript

## Local setup — Builds 1, 2, and 3

### Requirements

- PHP 8.2 or newer within PHP 8.x.
- Composer 2.
- MySQL for Wampoon, or SQLite for the isolated demonstration.
- PHP PDO and `pdo_mysql` (MySQL) or `pdo_sqlite` (SQLite).
- Wampoon on Windows for the commands below.

### Install dependencies

Open a PowerShell terminal in the TableQuest folder containing `composer.json`.

Run:

```powershell
& "E:\Wampoon\composer.bat" install
```

If Composer and PHP are configured on PATH, use `composer install`.

### Import the database

For a fresh MySQL install, import the schema below. To carry forward an existing database, follow the [game and payload migration instructions](docs/SCHEMA.md) using a verified backup.

1. Open `E:\Wampoon\WampoonControl.exe`.
2. Start MySQL and the services required to open phpMyAdmin.
3. Open phpMyAdmin.
4. Select **Import**.
5. Import `db/tablequest-phpmyadmin.sql`.
6. Confirm the `tablequest` database and its tables exist.

### Local configuration

If `config.local.php` does not exist, create it:

```powershell
Copy-Item config.example.php config.local.php
```

In `config.local.php`, set the database connection and application URL:

```php
'dsn' => 'mysql:host=127.0.0.1;port=3306;dbname=tablequest;charset=utf8mb4',
'db_user' => 'root',
'db_password' => '',
'app_url' => 'http://localhost:8085',
```

Use your actual MySQL port, username and password. Keep the remaining settings from the example.

Do not commit `config.local.php` or actual credentials.

### Synthetic seed data

The supplied synthetic games are:

| ID | Name | Price in cents | Stock |
|---|---|---:|---:|
| 1 | Catan | 5999 | 12 |
| 2 | Azul | 4499 | 8 |
| 3 | Wingspan | 7499 | 5 |
| 4 | Codenames | 2999 | 20 |
| 5 | Dixit | 4999 | 0 |
| 6 | Ticket to Ride | 6999 | 9 |

Populate an empty configured database with the explicit seed command below. It preserves any nonempty games table:

```powershell
& "E:\Wampoon\apps\php\php.exe" -d "extension_dir=E:/Wampoon/apps/php/ext" -d "browscap=" bin/seed-games.php
```

Normal HTTP startup must not automatically reseed an empty database.

Verify the stored rows in phpMyAdmin:

```sql
SELECT id, name, price, stock, genre, deleted FROM games ORDER BY id;
```

### Start the backend

Create the session directory once:

```powershell
New-Item -ItemType Directory -Force -Path "E:\Wampoon\apps\temp\sessions"
```

From the TableQuest repository root, start PHP:

```powershell
& "E:\Wampoon\apps\php\php.exe" -d "extension_dir=E:/Wampoon/apps/php/ext" -d "browscap=" -d "session.save_path=E:/Wampoon/apps/temp/sessions" -S localhost:8085 -t public public/router.php
```

Keep the terminal running. Press **Ctrl+C** to stop the server.

The overrides correct Wampoon's extension and session paths and disable the unavailable browscap file.

### Local URLs

| Purpose | URL |
|---|---|
| Home | http://localhost:8085/ |
| HTML shop | http://localhost:8085/shop |
| HTML game detail | http://localhost:8085/games/1 |
| JSON game collection | http://localhost:8085/api/v1/games |
| JSON individual game | http://localhost:8085/api/v1/games/1 |
| API demonstration page | http://localhost:8085/build1 |

The current isolated SQLite checks pass all four required HTTP cases and browser states. See [Build 1 demonstration guide](docs/BUILD1-GUIDE.md) for the two test servers, Postman requests, actual results, and remaining submission evidence.

### Project structure

| Path | Purpose |
|---|---|
| `public/index.php` | Backend entry point and Slim routes |
| `public/router.php` | Local development-server router |
| `public/` | Public files and browser assets |
| `src/Controller/` | Request and page controllers |
| `src/Model/` | PDO database access and models |
| `src/Service/` | Application services |
| `src/translations/` | English and French translations |
| `templates/` | Twig views |
| `db/` | Database schema and fixtures |
| `bin/` | Command-line scripts |
| `docs/` | API and project documentation |
| `tests/` | Existing project checks |
| `Images/` | Image resources |
| `var/` | Local runtime data |
| `vendor/` | Composer dependencies |
| `composer.json` and `composer.lock` | Dependency requirements and locked versions |
| `config.example.php` | Secret-free configuration example |
| `config.local.php` | Local configuration; keep out of Git |

## API Documentation

The TableQuest API is documented using the OpenAPI 3.0 specification.

[View the TableQuest OpenAPI specification](docs/openapi.yaml)

## Main API Resources

- Games
- Restaurant locations
- Reservations
- Orders
- Users

## Database Schema

[Current editable schema](FINALdatabseSchema.drawio) · [Tables, keys and game columns](docs/SCHEMA.md)

Games now use separate columns and a game_locations membership table. Existing databases need the [verified migration](docs/SCHEMA.md) before using this version.

## ER diagram
<img width="2257" height="1199" alt="ERdiagramyes drawio" src="https://github.com/user-attachments/assets/5fa24df0-892e-4801-8506-27a19419fb54" />




## Build 2 code and demonstration notes

Read [the representation matrix](docs/REPRESENTATIONS.md), [the security plan](docs/SECURITY-PLAN.md) and [the current test record](docs/BUILD2-VERIFICATION.md). The Word demonstration guide is supplied separately. Email setup remains available in [EMAIL_SETUP.md](docs/EMAIL_SETUP.md) and [BREVO_SETUP.md](docs/BREVO_SETUP.md); the editable templates remain in docs/email-templates.

Run composer install after pulling these changes because Symfony YAML is now a locked dependency. Do not install development changes directly over a submitted build. Commit the new model/controller files together with their updated callers when preparing the reviewed release.

