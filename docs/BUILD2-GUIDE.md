# Build 2: start here and demo guide

Build 2 is due October 29, 2026. This guide implements the seven requirements in the supplied project-guide screenshots. The teacher's focused demo has six parts. Follow any separate LEA submission instructions as well.

## 1. Use the prepared branch

Use **build2-deliverable**. It starts from `lab7-client-updated` at `3bfed1438b41856824984b6d4cd4c4a85733e550`, preserving the Lab 7 client and accumulated website work. Do not start a second branch or overwrite main with copied folders.

In GitHub Desktop:
1. Select the existing TableQuest repository.
2. Click **Fetch origin**.
3. Open **Current branch**, find **build2-deliverable**, and select it.
4. If Desktop shows **Pull origin**, click it.
5. If Desktop asks about uncommitted changes, keep them on their original branch or commit them there before switching. Do not discard changes.
6. Use **Repository → Open in Visual Studio Code**. Confirm `client/index.html`, `src/Controller/OutingController.php` and this guide exist.

You already have the remote branch. There is no need to click New branch, compare-and-pull-request, or merge to demonstrate it. GitHub changes do not update your Windows folder until you fetch and switch/pull.

## 2. Open a terminal in the project

In VS Code choose **Terminal → New Terminal** and select PowerShell. This must be the repository root containing `composer.json`, `public`, `src`, and `client`.

Run `Get-Location` and `Get-ChildItem`. The example location is `E:\Wampoon\htdocs\TableQuest-Audreane`; your actual folder may be on D: or have a different name. Use the folder opened by GitHub Desktop, rather than an older copy.

If needed:

```powershell
Set-Location "E:\Wampoon\htdocs\TableQuest-Audreane"
```

## 3. Prepare PHP and dependencies

Use PHP 8.2+ within PHP 8.x and Composer 2. Enable PDO, `pdo_mysql` for MySQL or `pdo_sqlite` for fixtures; cURL for live weather; SimpleXML for the automated XML checks. The project retains its existing Composer lock file.

If PHP is on PATH:

```powershell
$php = (Get-Command php).Source
& $php -v
& $php -m
composer install
```

If PHP is not on PATH, select your actual Wampoon executable. For example:

```powershell
$php = 'E:\Wampoon\apps\php\php.exe'
& $php -v
& 'E:\Wampoon\composer.bat' install
```

Use your actual Wampoon folder. Some installations have a versioned PHP subfolder or are under `E:\eCommerce\Wampoon`. Do not paste an example path unless the file exists. Keep `$php` defined in each terminal where you run these commands. If Wampoon has a broken `extension_dir`, fix php.ini or add `-d "extension_dir=E:/Wampoon/apps/php/ext"` after `& $php` using your real folder.

## 4. Configure and migrate the database

Back up your existing database first using phpMyAdmin → database → Export → Quick → SQL.

Keep your existing `config.local.php`. If it does not exist:

```powershell
Copy-Item config.example.php config.local.php
```

It must start with `<?php` and **return an array**, for example:

```php
<?php
return [
    'dsn' => 'mysql:host=127.0.0.1;port=3306;dbname=tablequest;charset=utf8mb4',
    'db_user' => 'root',
    'db_password' => '',
    'app_url' => 'http://localhost:8085',
];
```

Use your real database settings. This local file stays out of Git. If this is a fresh MySQL database, import `db/tablequest-phpmyadmin.sql` in phpMyAdmin first. Do not reimport that SQL over your working data merely to update this branch.

Run the non-destructive Build 2 migration:

```powershell
& $php bin/build2-migrate.php
```

It creates the missing locations table and explicitly seeds the three synthetic cafe locations only if that table is empty. Existing locations, games, users, orders and reservations are retained. Repeating the command preserves nonempty locations. No HTTP request reseeds games or locations. No changes to existing game columns are required.

Only if this is a fresh demonstration database with no games:

```powershell
& $php bin/seed-games.php
```

SQLite alternative: the default example configuration creates the schema in `var/tablequest.sqlite`; run the same two explicit commands. Do not commit your database or credentials.

## 5. Start the app and prepare an administrator

```powershell
& $php -d browscap= -S localhost:8085 -t public public/router.php
```

Keep that terminal open. Stop with Ctrl+C. Open `http://localhost:8085/`.

Register your own account at `http://localhost:8085/register`. In a second terminal in the same root, define `$php` again and run, substituting the email you registered:

```powershell
& $php bin/admin.php grant 'YOUR-REGISTERED-EMAIL'
```

Log in at `http://localhost:8085/login`, then open `http://localhost:8085/client`. The page should say **Administrator session ready. Editing is enabled.** A public visitor may browse but cannot edit. Use the same hostname throughout; localhost and 127.0.0.1 have separate browser cookies.

The original Build 1 browser page is `http://localhost:8085/build1`. This server command avoids Apache subfolder URL confusion. The client also derives its API base from its script URL for Apache installations.

## 6. Import Postman

Import `docs/TableQuest-Build2.postman_collection.json`. Set collection variables `baseUrl` to `http://localhost:8085`, `email` to your account, and `password` to your password **locally**. Do not export filled-in passwords.

Run **Login form (get CSRF)**, **Log in**, then **Administrator client session** in order. Postman retains the session cookie; the scripts capture the form CSRF and then the new token after login. Browser cookies are separate from Postman cookies.

Mutation requests require the session cookie plus `X-CSRF-Token: {{csrf}}`. Use `Content-Type: application/json` for POST/PUT/PATCH. `Accept` chooses JSON or XML. Capture the created ID from the POST response; the collection does this automatically into `gameId`. The login body is form-urlencoded because it uses the existing website login form.

## 7. Present this six-part demo

### Part 1 — continuity (about 45 seconds)

In Postman run:
- GET `/api/v1/games/1` → 200, one game.
- GET `/api/v1/games` → 200, array of games.
- GET `/api/v1/games/999999` → 404.

Open `/build1` to show the original simple item/list page still works. Say: “These are our original database-backed GET operations. Build 2 retains their response shapes.” If ID 1 has been deleted in your working database, use an existing game ID and update the request.

### Part 2 — collection controls (about 45 seconds)

GET `/api/v1/games?name=a&sort=name&direction=asc&limit=1&page=1`.
Point out `metadata`, `data`, and `links.next`. Follow the returned next URL (Postman's **Follow next link** request uses the saved path). Show that `name`, `sort`, and `direction` remain in the URL. On `/client`, set the name filter to `a`, sort by name, click Search, then Next. Sort ties use the unique game ID.

Also run `?name=NO_MATCH` (200, empty data), `?page=99999` (200, empty data), and `?limit=51` (400). Bare `/games` intentionally stays a Build 1 array; adding collection parameters selects the paginated envelope.

### Part 3 — connected editing workflow (about 90 seconds)

On `/client`, click **Create new game**. Enter:
- Name: `Build 2 demo game`
- Genre: `family`
- Price in cents: `2500`
- Stock: `3`

Click Save changes. Note the returned ID. Filter for the game, click Edit, change its name to `Build 2 edited game`, and save. Search the new name. Click **Add 1 stock** to demonstrate PATCH.

In Postman GET `/api/v1/games/{your ID}` to prove persistence across clients. In phpMyAdmin run `SELECT id, data, deleted FROM games WHERE id = YOUR_ID;` to show the stored record. Finally delete only this demo game through its Delete button and read it again (404). DELETE returns 204 with no body and uses soft deletion; repeating it is harmless.

The same create/edit/patio-toggle/delete workflow is available for locations. Weather currently supports the three seeded city locations (IDs 1–3); forecasts for arbitrary new locations remain Build 3 work.

### Part 4 — representations and a failure (about 60 seconds)

Send GET `/api/v1/games/1` with `Accept: application/json`, then `Accept: application/xml`. Compare the same ID, name, price and stock. XML carries explicit type attributes to preserve booleans, integers, lists and nulls.

Then send `Accept: application/yaml` → 406, or authenticated PATCH with `{"stock":"5"}` → 422 because stock must be an integer. Send `Content-Type: text/plain` on an authenticated write → 415. Show `X-Request-ID` and the matching structured server log entry. No PHP stack trace or SQL error should be sent to the API client.

### Part 5 — composite resource and upstream failure (about 60 seconds)

On `/client`, choose Le Plateau, tomorrow's date and 18:00; click **Load location and weather**. Point to `sources.location` (TableQuest database) and `sources.weather` (Open-Meteo). In Postman run GET `/api/v1/outing?location=1&date=YYYY-MM-DD&time=18:00`, replacing the date with tomorrow.

The external forecast requires PHP cURL and internet access. Forecasts cover approximately 16 days; dates 20–90 days away return an explicit outside-forecast status without inventing weather. A live provider run must be checked on your computer before claiming live success.

To show a controlled failure without changing your real database, open another PowerShell terminal, define `$php`, and run:

```powershell
& $php bin/build1-fixtures.php
$env:TABLEQUEST_BUILD1_FIXTURE = 'populated'
$env:TABLEQUEST_WEATHER_FAILURE = '1'
& $php -d browscap= -S localhost:8088 -t public public/router.php
```

Open `http://localhost:8088/client` and use its outing form with tomorrow's date. Public browsing is enough for this part. The response is 200 with local location data, `degraded: true`, `weather: null`, and an explicit warning. The failure switch works only on the PHP development server with an isolated fixture database; there is no public query flag for forcing failure. Ordinary `/api/weather` retains its existing 503 policy; the composite deliberately retains useful local data.

Afterward Ctrl+C and clear the variables in that terminal:

```powershell
Remove-Item Env:TABLEQUEST_BUILD1_FIXTURE
Remove-Item Env:TABLEQUEST_WEATHER_FAILURE
```

### Part 6 — tests and honest remaining work (about 45 seconds)

In a terminal:

```powershell
New-Item -ItemType Directory -Force var/test-sessions
& $php -d session.save_path=var/test-sessions tests/run.php
& $php tests/build2.php
& $php tests/build2-http.php
```

Show `docs/responses/build2-current.json` and the manifest. Build 2 tests use an isolated in-memory SQLite database and deterministic weather adapter. They do not send email or edit your configured database. `build2-http.php` starts its own fixture server on port 8090 and needs cURL plus `proc_open`; close another server on that port or pass a free port, e.g. `tests/build2-http.php 8091`. It resets only the isolated Build 1 fixture games and creates a synthetic fixture admin, then tests the full HTTP login/edit/composite path.

To rerun the original HTTP regressions: run `bin/build1-fixtures.php`; start two additional terminals with `$env:TABLEQUEST_BUILD1_FIXTURE = 'populated'` on port 8086 and `'empty'` on port 8087 using the same server command. In a fourth terminal run `& $php tests/build1.php`. Keep each server running during the check. Clear fixture variables when finished. Fixture creation resets only `var/build1/*.sqlite` games, never the configured database. These checks temporarily alter and then restore a synthetic row.

Say: “Build 3 will finish the representation coverage, security audit, arbitrary-location forecast mapping, concurrency and performance hardening, and the remaining project resources. This manifest distinguishes implemented checks from local live verification.”

## Submission checklist

- Push/fetch this branch and record its exact commit SHA (`git rev-parse HEAD`).
- Supply repository/branch URL, manifest, OpenAPI, Postman requests, and test evidence.
- Confirm the teacher can access the repository. We cannot verify the teacher's account access from this task.
- Record real contributors/reviewers; no review is claimed by the generated manifest.
- Capture your own MySQL/phpMyAdmin and live browser/provider evidence before submission.
- Submit through LEA as instructed. A Git push is not an LEA submission.

## Website admin integration and game columns

The games workflow is available in the actual website at
`http://localhost/TableQuest/public/admin?tab=games`; `/client` remains an
optional additional API demonstration. The website list uses API filtering,
sorting and pagination; its editor uses API reads, creation, updates, stock
patches, image uploads and confirmed soft deletion. Existing rich game fields
and custom categories remain available.

Game attributes now occupy separate database columns, and `game_locations`
stores memberships. See [the migration and website workflow](GAME-COLUMNS.md)
before updating another existing database. Games collection filtering, sorting
and pagination execute in SQL. The locations collection retains its previous
implementation. JSON/XML response-format tests still belong in Postman; the
normal website intentionally uses JSON without exposing transport controls to
administrators. This change does not complete deferred YAML/input formats or
the remaining weather/submission checks in the manifest.
