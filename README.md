# TableQuest

**Kiara Bartuccio and Audréane Deschênes · Web Services · Fall 2026**

We built TableQuest for a board game café. Customers can browse and buy games, see café locations and menus, and book a table. Their account keeps track of reservations and orders. Staff can edit games and stock and manage reservations and orders. The site is available in English and French.

We used PHP with Slim 4, Twig templates, JavaScript, and MySQL/MariaDB. SQLite works for local demos and automated tests.

## Run it locally

Use PHP 8.2 or newer in the PHP 8 series and Composer 2. Enable PDO with `pdo_sqlite` or `pdo_mysql`, plus cURL, mbstring, and SimpleXML. PHP needs write access to `var/` for sessions and local data.

### Quick demo with SQLite

Run these commands from the project folder on a fresh checkout.

```powershell
composer install
php bin/build2-migrate.php
php bin/seed-games.php
php -S 127.0.0.1:8085 -t public public/router.php
```

Open [TableQuest](http://127.0.0.1:8085/). The two scripts add three café locations and six games when their respective tables are empty. Both use the database selected in `config.local.php` if that file exists. Use a fresh checkout for a separate SQLite demo.

To try email verification or password reset locally, create `config.local.php` from `config.example.php`, set `app_url` to `http://127.0.0.1:8085`, and set `mail.transport` to `file` in the nested `mail` array. Open the test message in `var/mail/` to follow its link. For SMTP or Brevo, see the [email setup](docs/EMAIL_SETUP.md) and [Brevo instructions](docs/BREVO_SETUP.md).

### Wampoon with MySQL or MariaDB

1. Start Apache and MySQL in Wampoon. In phpMyAdmin, import [the schema](db/tablequest-phpmyadmin.sql) for a fresh installation. For an existing database, back it up and follow the [migration instructions](docs/SCHEMA.md).
2. Copy `config.example.php` to `config.local.php`. Set the MySQL DSN, database username and password, and `app_url` to match your installation. With the project in `htdocs/TableQuest`, the usual URL is `http://localhost/TableQuest/public/`.
3. Install dependencies and seed the demo catalogue. If you use the portable Wampoon installation, adjust the first line to point to your Wampoon folder.

```powershell
$wampoon = 'E:/eCommerce/Wampoon'
$php = "$wampoon/apps/php/php.exe"
$phpFlags = @('-d', "extension_dir=$wampoon/apps/php/ext", '-d', 'browscap=')
& $php @phpFlags "$wampoon/apps/composer/composer.phar" install
& $php @phpFlags bin/build2-migrate.php
& $php @phpFlags bin/seed-games.php
```

Keep local configuration and credentials out of Git. Use `public/` as the web document root when setting up a separate virtual host.

## Try the site and API

- Open `/shop` to browse the catalogue and `/book` to reserve a table. Patio bookings display the forecast when it is available. If the forecast fails, you can still book a table. [Weather integration](docs/WEATHER.md)
- Register at `/register` to try order and reservation history. Checkout uses a simulated payment and holds stock for 15 minutes. [Checkout details](docs/CHECKOUT.md)
- To try staff tools, register a separate demo account, then run `php bin/admin.php grant admin@example.test` using that account's email. Sign in and open `/admin?tab=games`.
- Open `/build1` for the original game API demo or `/client` for the JavaScript client. Try `GET /api/v1/games` and `GET /api/v1/games/1` after seeding. Catalogue collections support filters, sorting, and pagination. The versioned API supports JSON, XML, and YAML.

## Course deliverables

| Deliverable | What to open |
| --- | --- |
| Build 1 | [Demo guide](docs/BUILD1-GUIDE.md), [manifest](docs/BUILD1-MANIFEST.md), [Postman collection](docs/TableQuest-Build1.postman_collection.json) |
| Build 2 | [Demo walkthrough](docs/BUILD2-WALKTHROUGH.md), [manifest](docs/BUILD2-MANIFEST.md), [Postman collection](docs/TableQuest-Build2.postman_collection.json) |
| Build 3 | [Manifest](docs/BUILD3-MANIFEST.md), [setup and demo sequence](docs/BUILD3-RELEASE.md), [Postman collection](docs/TableQuest-Build3.postman_collection.json) |
| D4 QA | [Evidence index](docs/D4-EVIDENCE.md), [QA plan](docs/TableQuest_QA_Plan_.docx), [QA report](docs/TableQuest_QA_Report.docx), [D4 evidence document](docs/TableQuest_D4_Evidence.docx), [Postman collection](docs/TableQuest_D4_QA.postman_collection.json) |
| API | [OpenAPI](openapi.yaml), [endpoint summary](docs/ENDPOINTS.md), [request and response formats](docs/REPRESENTATIONS.md) |
| Database | [Schema and migrations](docs/SCHEMA.md), [schema drawing](FINALdatabseSchema.drawio), [ER diagram](FINALerDiagram.drawio), [catalogue sharing](docs/CATALOG-SHARING.md) |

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
| `client/` | Standalone JavaScript API demo |
| `db/` | SQL schemas and shared catalogue data |
| `bin/` | Database setup, migration, and demo scripts |
| `tests/` | Automated checks and local weather fixtures |
| `docs/` | Course documents, API contracts, Postman collections and saved QA evidence |
| `var/` | Local sessions, SQLite databases, test results and email previews |

## Where to follow a request

[public/index.php](public/index.php) loads the [configuration](src/config.php) and maps URLs to controllers. [ApiPolicy](src/Middleware/ApiPolicy.php) handles response formats, request IDs and error logging for the versioned API.

- **Café menu** — [Menu data](src/menu.php) keeps both languages, the price and the photo together for each item. [The menu template](templates/menus.html.twig) displays the selected language.
- **Game editing** — [admin-games.js](public/assets/admin-games.js) sends staff edits to [CatalogApiController](src/Controller/CatalogApiController.php). [GameModel](src/Model/GameModel.php) saves the game and its café locations.
- **Patio forecasts** — [OutingController](src/Controller/OutingController.php) combines a stored location with the forecast from [Weather](src/Service/Weather.php).
- **Customer requests** — [MemberApiController](src/Controller/MemberApiController.php) handles the signed-in customer's reservations, cart and orders. See the [access rules](docs/SECURITY-PLAN.md).
