# Build 3 reproduction and deployment record

Status: working-tree candidate on shared `build3`, based on `1af0f6c6bfd6ea5db9eef2151eb5e0e2683ceeb8`. Final reviewed SHA and deployment URL: **pending**. Do not label this base SHA as containing the new APIs. Do not move an existing submitted tag.

## Runtime and installation

Verified here: PHP 8.5.1, MariaDB 11.8.5, SQLite 3.49.2. Composer requires PHP ^8.2. Required extensions include PDO plus pdo_mysql/pdo_sqlite, SimpleXML/libxml, mbstring and cURL for integration/HTTP checks. Install the locked dependencies, even if a vendor folder already exists; this inspection found Symfony YAML missing from the local vendor directory.

After the authors review and commit the source, record `git rev-parse HEAD` and the repository URL in the submission record. Reproduce from that exact commit in a separate directory; keep this shared checkout on `build3`. Run `composer install`, not `composer update`. Keep private configuration, session files, logs and database backups outside the release packet.

For this Wampoon installation use:

```powershell
$php = 'E:/eCommerce/Wampoon/apps/php/php.exe'
$phpFlags = @('-d', 'extension_dir=E:/eCommerce/Wampoon/apps/php/ext', '-d', 'browscap=')
& 'E:/eCommerce/Wampoon/composer.bat' install --no-interaction --prefer-dist
```

On a configured PATH, `composer install` is sufficient. No dependency versions were changed for Build 3.

Run commands from `E:\eCommerce\Wampoon\htdocs\TableQuest`. The current local
website is `http://localhost/TableQuest/public/`; the versioned API is
`http://localhost/TableQuest/public/api/v1`. Generated OpenAPI/Postman defaults
use this installation path; configure a different origin/path on another machine.

## Configuration and schema

Copy `config.example.php` to ignored `config.local.php` for a fresh installation only. Configure `dsn`, `db_user`, `db_password`, `app_url`, timezone and optional mail/provider settings locally. Do not display or export the file. Disable mail for synthetic testing. Existing installations still require the documented [game-column migration](SCHEMA.md); never import a fresh schema over an existing application database.

The location-coordinate update adds nullable latitude/longitude columns at
startup for existing column-based location tables, preserving their rows.
JSON-based installations keep coordinates inside their data document.
LocationModel supports both layouts for reads/writes. Enter real coordinates
through administrator location POST/PUT; do not copy the temporary ID-4 fixture
into a real catalogue. The original three city-coordinate fallbacks remain.
Existing orders missing their details column gain an empty JSON-object default
at startup; this does not reconstruct unavailable historical contact details.
Back up existing databases before schema upgrades; MySQL DDL is not an ordinary
rollbackable application mutation. Clean-checkout reproduction is still pending.

For a fresh synthetic demo, use the isolated fixtures:

```powershell
& $php @phpFlags bin/build1-fixtures.php
$env:TABLEQUEST_BUILD1_FIXTURE = 'populated'
& $php @phpFlags -S 127.0.0.1:8086 -t public public/router.php
```

The fixture command rebuilds only `var/build1/populated.sqlite` and `empty.sqlite`; do not run it while another fixture test/server is using those files. Production/configured databases are not used. These fixture paths are explicitly guarded in the public entry point and work only under PHP's CLI development server. The fixture seed is synthetic; normal HTTP startup does not seed games. Remove the fixture environment variable from the shell when finished. Use the existing [Build 2 walkthrough](BUILD2-WALKTHROUGH.md) for the retained administrator/pages workflow.

For a relational reproduction run the explicit synthetic test command below. It reads connection settings privately, creates a unique `tq_build3_test_*` schema, strips the schema file's fixed CREATE DATABASE/USE statements, seeds synthetic accounts/catalogue and retains the schema for inspection. It never resets or selects the configured application database. Repeated runs create separate schemas; ask the database owner to remove only confirmed test schemas later. A failed early attempt may also leave a synthetic schema.

## Commands and evidence

```powershell
& $php @phpFlags tests/run.php
& $php @phpFlags tests/representations.php
& $php @phpFlags tests/admin-games-api.php
& $php @phpFlags tests/game-columns.php
& $php @phpFlags tests/genre-codes.php
& $php @phpFlags tests/build3.php
& $php @phpFlags tests/build3.php --mysql
& $php @phpFlags tests/build3-http.php
```

`composer test` remains the application suite; `composer test:build3` runs isolated member checks; `composer test:api` runs the representation, admin, member and HTTP suites. PATH must resolve a suitable PHP with extensions. The CLI application suite now uses the OS temporary directory for sessions rather than a hard-coded Wampoon path.

HTTP tests launch their own server and use disposable SQLite fixtures. Default port is 8090; pass another free unprivileged port as the first argument if needed. Do not run fixture-based suites concurrently. Reports under `docs/responses/build3-*.json` identify database, test mode and checks. SQL tests are Slim dispatch on real PDO/database storage, not real network HTTP; HTTP checks are separate. No browser rendering or live provider success is implied.

The earlier full-suite command transcript is `docs/responses/build3-regression.txt`; structured command exit codes are in `build3-regression.json`. Member and HTTP reports include `sourceFilesSha256`: compare those hashes with `Get-FileHash -Algorithm SHA256 <path>` before attributing a saved pass to changed sources. The deterministic ownership regression commits reassignment before the PUT writer transaction; the additional two-process test below covers overlapping reassignment and PUT. Neither establishes every concurrent schedule. Follow `BUILD3-QA.md` for completed date/HEAD regression results, remaining validation work and pending partner acknowledgment.

The rollback/error-mapping correction was recorded in `build3-reservation-retest.txt` with exit codes in `build3-reservation-retest.json`; the earlier full transcript remains historical. The MariaDB member suite also launches `tests/build3-ownership-worker.php` for a simultaneous ownership-change test. It requires `proc_open` and permission to inspect `information_schema.INNODB_LOCK_WAITS`/`INNODB_TRX` (normally PROCESS privilege). It fails rather than claiming concurrency success if the lock wait cannot be observed. Connection secrets are passed privately over stdin, never command arguments. Temporary event files contain only readiness/connection ID and outcome, and are removed after the test. The synthetic schema is retained as before. No production database or external provider is used.

The subsequent malformed-date/HEAD correction is recorded in `build3-date-head-retest.txt` and `build3-date-head-retest.json`; these are now the latest four-suite results (application, SQLite, MariaDB and HTTP). The member reports include a parsed redacted `safeLogSample`, not a raw timestamped line or a JSON string. Match it to its response by request ID. `build3-date-head-first-attempt.*` preserves the initial failed log-status assertion; it is not passing evidence. Date/HEAD cases are now implemented and tested; remaining limits are listed in the QA record.

Composer metadata and dependencies were preserved during this correction; `build3-composer-preservation.json` records before/after hashes. Do not manually edit `vendor/composer/installed.php` or its reference SHA. When generated dependencies/autoload metadata need refreshing on another installation, run the documented locked `composer install` command.

The complete review patch is `docs/responses/build3-review.patch`. It includes tracked changes and new source/document/test/evidence files, excluding the patch itself and ignored local runtime data. It is a review artifact, not a submitted commit or proof of clean-checkout reproduction. No commit or push was requested for this snapshot.

Regenerate both OpenAPI copies and Build 3 Postman requests with `php bin/update-build3-contract.php`. This is a repository maintenance script, not a runtime endpoint. The JSON serialization in `.yaml` files is valid YAML as in Build 2. See `REPRESENTATIONS.md` for typed XML. Import the new Postman collection and supply local credentials; never export real credentials, cookies or CSRF/checkout tokens. The matrix folder creates and cancels synthetic reservations and must run against a disposable demonstration database.

## Demonstration sequence

1. From the reviewed commit, install locked dependencies and prepare the isolated synthetic database. Record exact SHA/runtime and check that configured live data was not touched.
2. Log in through `/login`, GET `/api/v1/session`, set your cart, POST `/api/v1/orders/quote`, review the returned totals, then POST `/api/v1/orders` with only that token. Read the resulting order. This is course/demo checkout; it does not charge real payment.
3. POST a reservation using the documented fields and tomorrow's date. Use a separate customer cookie jar to attempt GET/PUT/DELETE of the original ID; expect 404, then verify the original owner can still read it. Show customer catalogue writes denied with 403 and missing session denied with 401.
4. Show bounded/filter-preserving collections, the nine format pairs, location games and outing. Label forced weather failure as synthetic. Demonstrate full-capacity 409 or injected rollback via the test suite and inspect the retained synthetic SQL rows.
5. Run suites and attach the reports. Record independent peer results against the chosen SHA. Do not present the generated Postman collection as an executed run.

## Deployment readiness and final validation (not performed)

A deployment target has not been supplied. Before delivery, configure the document root to `public`, private settings outside public access, HTTPS, production error settings, least-privilege database credentials, session storage/cookies, provider timeouts/quotas and safe web-server/proxy logging. Use nonpublic maintenance/backup procedures for existing-schema migrations; never reset live data. Confirm static assets, rewrite/base-path handling and mail behavior on the actual target.

On the deployed URL, repeat original GET 200/404/populated/empty checks on synthetic data, normal page navigation, login/logout/session invalidation, CSRF/role/cross-user checks, representative mutation/readback/rollback, each representation, the composite/provider failure cases and client workflows. Inspect database rows and application/server logs without exporting secrets. Record deployed SHA, URL, time, reviewer, expected/actual results, defects and rollback destination. Freeze the reviewed tag only after this validation and the authors' submission/access checks. None of those deployment or submission actions is claimed complete here.
