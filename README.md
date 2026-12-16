# TableQuest

Kiara Bartuccio and Audréane Deschênes | Web Services | Fall 2026

We built TableQuest for our Web Services project. We started with a list of board games and a page that could look up a game by ID. By the last build, we were using that same catalogue in the shop, on the café pages and in the staff dashboard.

Customers can book a table, check the patio forecast and order games in English or French. Staff can update stock, change café hours and manage bookings and orders. Checkout uses a demo card and never charges anyone.

We used PHP, Slim 4, Twig and JavaScript. Run TableQuest locally in Wampoon with Apache and MySQL or MariaDB. There is no hosted version. We use SQLite for automated tests and sample data.

## Run it locally

You’ll need PHP 8.2 or later in the 8.x series, Composer 2, cURL, mbstring and SimpleXML. Enable `pdo_sqlite` for the demo or `pdo_mysql` for Wampoon. PHP writes sessions and local data to `var/`.

### Wampoon with MySQL or MariaDB

1. Put the project in `Wampoon/htdocs/TableQuest`. Start Apache and MySQL or MariaDB in Wampoon. In phpMyAdmin, import [the schema](db/tablequest-phpmyadmin.sql) for a fresh installation. For an existing database, back it up and follow the [migration instructions](docs/SCHEMA.md).
2. If `config.local.php` doesn’t exist yet, copy `config.example.php` to that name. Set `dsn`, `db_user`, `db_password` and `app_url`. Our project folder was `htdocs/TableQuest`, so we used `http://localhost/TableQuest/public/`.
3. Install dependencies and seed the demo catalogue. If you use the portable Wampoon installation, the commands assume the project is in `Wampoon/htdocs/TableQuest`. For a different layout, set `$wampoon` to the Wampoon folder.

```powershell
$wampoon = (Resolve-Path ../..).Path
$php = "$wampoon/apps/php/php.exe"
$phpFlags = @('-d', "extension_dir=$wampoon/apps/php/ext", '-d', 'browscap=')
& $php @phpFlags "$wampoon/apps/composer/composer.phar" install
& $php @phpFlags bin/build2-migrate.php
& $php @phpFlags bin/seed-games.php
```

Open [TableQuest](http://localhost/TableQuest/public/) on the computer running Wampoon. Keep local configuration and credentials out of Git.

When an admin uploads a game photo, PHP saves it in `public/assets/uploads/games/` and stores its path in `games.image`. Back up that folder along with the database.

### Optional email delivery with Brevo

Email is off by default. You can book a table and place a simulated order without an API key. To receive emails, set `mail.transport` to `brevo` in `config.local.php` and supply your own Brevo API key through `mail.brevo_api_key` or `TABLEQUEST_BREVO_API_KEY`.

Follow the [Brevo setup guide](docs/BREVO_SETUP.md) to configure your sender and match the [email templates](docs/email-templates/README.md) to your account. Open verification and password reset links on the computer running Wampoon.

### Optional SQLite setup for testing

Run these commands from the project folder on a fresh checkout. If you already have a `config.local.php`, check its database settings first. Both setup scripts use the database selected there.

```powershell
composer install
php bin/build2-migrate.php
php bin/seed-games.php
php -S 127.0.0.1:8085 -t public public/router.php
```

Open [TableQuest](http://127.0.0.1:8085/). The scripts add three cafés and six games if their tables are empty.

To try verification and password reset emails locally, copy `config.example.php` to `config.local.php`. Set `app_url` to `http://127.0.0.1:8085` and set `transport` to `file` inside `mail`. Open the message in `var/mail/` to follow the link. See [email setup](docs/EMAIL_SETUP.md) or [Brevo setup](docs/BREVO_SETUP.md) for other options.

## What to try first

1. Open `/shop` and select a game. In the browser's Network tab, compare the price and stock from `GET /api/v1/games` with the response for the selected game, such as `GET /api/v1/games/1`. The [website script](public/assets/app.js) refreshes these values on both pages.
2. Register at `/register` and sign in. Go to `/book`, choose a café with a patio and pick tomorrow’s date. You can still book if the [forecast](docs/WEATHER.md) is unavailable.
3. Add a game from `/shop` to the cart and start [checkout](docs/CHECKOUT.md). Refresh the page to see that the 15-minute timer keeps counting down. Check My Orders and My Reservations from your account.
4. To try the staff dashboard, register a separate demo account. Run `php bin/admin.php grant admin@example.test` with that account’s email, then sign in and open `/admin?tab=games`.
5. Open **Admin → Locations** to add a café, edit its details or change its status. Use the Games tab to assign games to a new café. Set both coordinates for the weather forecast.

### Hours and closures

Set weekly hours for each café. Under **Holiday and special hours**, add a date, then enter its hours or check **Closed**. Save your changes. A date overrides just that day. Remove it and save to go back to the weekly schedule.

Reservations start at noon, 2, 4, 6 or 8 p.m. The entire two-hour visit must fit before closing. If a change affects a confirmed reservation, the editor links to the booking and leaves the existing schedule in place.

Temporary and permanent closures hide the café from public listings and booking choices. Both preserve its history and game assignments. Change the status to **Active** to reopen it.

To remove a café permanently, open its editor and expand **Delete location** at the bottom. Check the confirmation box and click **Delete location**. Reschedule or cancel any ongoing or upcoming confirmed bookings first. Deletion removes the café, its hours and its game assignments. Games and past reservations remain, with the café shown as **Deleted location** in booking history.

## Course deliverables

| Deliverable | What to open |
| --- | --- |
| Build 1 | [Demo guide](docs/BUILD1-GUIDE.md), [manifest](docs/BUILD1-MANIFEST.md), [Postman collection](docs/TableQuest-Build1.postman_collection.json) |
| Build 2 | [Demo walkthrough](docs/BUILD2-WALKTHROUGH.md), [manifest](docs/BUILD2-MANIFEST.md), [Postman collection](docs/TableQuest-Build2.postman_collection.json) |
| Build 3 | [Manifest](docs/BUILD3-MANIFEST.md), [setup and demo sequence](docs/BUILD3-RELEASE.md), [Postman collection](docs/TableQuest-Build3.postman_collection.json) |
| D4 QA | [Evidence index](docs/D4-EVIDENCE.md), [QA plan](docs/TableQuest_QA_Plan.docx), [QA report](docs/TableQuest_QA_Report.docx), [D4 evidence document](docs/TableQuest_D4_Evidence.docx), [Postman collection](docs/TableQuest_D4_QA.postman_collection.json) |
| API | [OpenAPI](docs/openapi.yaml), [endpoint summary](docs/ENDPOINTS.md), [request and response formats](docs/REPRESENTATIONS.md) |
| Database | [Schema and migrations](docs/SCHEMA.md), [schema drawing](FINALdatabseSchema.drawio), [ER diagram](FINALerDiagram.drawio) |

The Build 1 collection uses separate populated and empty servers. Follow its demo guide for those two URLs. For Builds 2, 3, and D4, set the collection's `baseUrl` to `http://127.0.0.1:8085` for the SQLite demo. Use disposable demo data for requests that change records.

## Run the checks

Run the regression, API, weather, reservation email and catalogue storage checks in sequence. The HTTP tests start a local server on port 8090. Leave that port free.

```powershell
composer test:local
```

For portable Wampoon, run these commands from the project folder with the `$wampoon` and `$php` variables from the setup above.

```powershell
$env:WAMPOON_ROOT_DIR = $wampoon
& $php "$wampoon/apps/composer/composer.phar" test:local
```

For a shorter run, use `composer test` for the core regression suite or `composer test:api` for the API suites. Run them one at a time because they share SQLite fixtures. See the [Build 1 guide](docs/BUILD1-GUIDE.md) for the two-server demo and the [Build 3 release notes](docs/BUILD3-RELEASE.md) for MariaDB concurrency checks.

Each suite that writes a JSON report replaces its previous copy in `var/test-results/`. The saved course evidence stays in [docs/responses](docs/responses/).

## Project folders

| Path | Contents |
| --- | --- |
| `public/` | Web entry point, router, CSS, JavaScript, and images |
| `src/` | Controllers, database models, services, API middleware, and translations |
| `templates/` | Twig pages and shared page components |
| `db/` | SQL schemas |
| `bin/` | Database setup, migration, and demo scripts |
| `tests/` | Automated checks and local weather fixtures |
| `docs/` | Course documents, API contracts, Postman collections and saved QA evidence |
| `var/` | Local sessions, SQLite databases, test results and email previews |

## How the pages get their data

[public/index.php](public/index.php) loads the [settings](src/config.php) and connects each URL to a controller. For the versioned API, [ApiPolicy](src/Middleware/ApiPolicy.php) handles formats, request IDs and error logs.

| Feature | Files to follow |
| --- | --- |
| Menu | [Menu data](src/menu.php) holds both languages, the price and the photo. [Twig](templates/menus.html.twig) picks the current language. |
| Game editor | [admin-games.js](public/assets/admin-games.js) sends changes to [CatalogApiController](src/Controller/CatalogApiController.php). [GameModel](src/Model/GameModel.php) saves the game and its locations. |
| Café hours | [LocationHours](src/Model/LocationHours.php) checks whether a visit fits. [LocationManager](src/Model/LocationManager.php) checks existing bookings before saving changes or deleting a café. |
| Patio bookings | [OutingController](src/Controller/OutingController.php) combines the café details with the forecast from [Weather](src/Service/Weather.php). |
| Customer accounts | [MemberApiController](src/Controller/MemberApiController.php) handles reservations, the cart and orders. See the [access rules](docs/SECURITY-PLAN.md). |

## AI assistance

ChatGPT and Codex helped with implementation, debugging, tests and documentation, including the location editor and booking rules. The [QA evidence](docs/D4-EVIDENCE.md) separates the team's manual checks from automated runs. The November report predates the location editor. Its results don't cover that feature.
