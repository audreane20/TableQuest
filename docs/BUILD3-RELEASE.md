# Build 3 setup and demonstration

Start with the [installation instructions](../README.md). The original test environment used PHP 8.5.1, MariaDB 11.8.5 and SQLite 3.49.2. For a repeatable run, check out the commit being evaluated in a separate folder and record its SHA with `git rev-parse HEAD`.

For the portable Wampoon setup, adjust the installation path in these commands.

```powershell
$php = 'E:/eCommerce/Wampoon/apps/php/php.exe'
$phpFlags = @('-d', 'extension_dir=E:/eCommerce/Wampoon/apps/php/ext', '-d', 'browscap=')
& $php @phpFlags 'E:/eCommerce/Wampoon/apps/composer/composer.phar' install --no-interaction --prefer-dist
```

The local Wampoon site runs at `http://localhost/TableQuest/public/`. Update the Postman base URL if the folder or port changes.

## Configuration and schema

Copy `config.example.php` to ignored `config.local.php` for a fresh installation only. Configure `dsn`, `db_user`, `db_password`, `app_url`, timezone and optional mail/provider settings locally. Do not display or export the file. Disable mail for synthetic testing. Existing installations still require the documented [game-column migration](SCHEMA.md); never import a fresh schema over an existing application database.

The combined build uses relational location and order fields. Existing
databases with JSON location or order payloads require the
[payload migration](SCHEMA.md#location-and-order-payload-migration) before
startup. It retains stored coordinates and historical receipt fields. Locations
that have individual fields without coordinates gain nullable latitude and
longitude columns. Enter real coordinates through administrator location
POST/PUT. The original three city-coordinate fallbacks remain.

For a fresh synthetic demo, use the isolated fixtures:

```powershell
& $php @phpFlags bin/build1-fixtures.php
$env:TABLEQUEST_BUILD1_FIXTURE = 'populated'
& $php @phpFlags -S 127.0.0.1:8086 -t public public/router.php
```

The fixture command rebuilds only `var/build1/populated.sqlite` and `empty.sqlite`; do not run it while another fixture test/server is using those files. Production/configured databases are not used. These fixture paths are explicitly guarded in the public entry point and work only under PHP's CLI development server. The fixture seed is synthetic; normal HTTP startup does not seed games. Remove the fixture environment variable from the shell when finished. Use the existing [Build 2 walkthrough](BUILD2-WALKTHROUGH.md) for the retained administrator/pages workflow.

The optional `--mysql` run creates a separate `tq_build3_test_*` database with synthetic accounts and games. It leaves the test database available for inspection. Each run creates a new database.

## Commands and evidence

```powershell
& $php @phpFlags tests/run.php
& $php @phpFlags tests/representations.php
& $php @phpFlags tests/admin-games-api.php
& $php @phpFlags tests/game-columns.php
& $php @phpFlags tests/genre-codes.php
& $php @phpFlags tests/payload-columns.php
& $php @phpFlags tests/build3.php
& $php @phpFlags tests/build3.php --mysql
& $php @phpFlags tests/build3-http.php
```

`composer test` remains the application suite; `composer test:build3` runs isolated member checks; `composer test:api` runs the representation, admin, member and HTTP suites. PATH must resolve a suitable PHP with extensions. The CLI application suite now uses the OS temporary directory for sessions rather than a hard-coded Wampoon path.

The HTTP suite starts a local server on port 8090. Pass a free port as the first argument to change it. Run the fixture suites one at a time because they share SQLite files. The HTTP tests exercise the web entry point. The SQL suites call Slim directly.

## Regression history

The historical runs below include commands, exit codes and output. New reports go to `var/test-results/`. The member and HTTP reports include source hashes so you can compare the tested files with your checkout. When Git metadata is unavailable, the commit is recorded as `null` and the working tree state as `unknown`.

- [November 14 regression run](responses/build3-regression.json)
- [Reservation rollback and error handling](responses/build3-reservation-retest.json)
- [Initial failure in the log status check](responses/build3-date-head-first-attempt.json)
- [Date validation, HEAD and log status retest](responses/build3-date-head-retest.json)

The MariaDB ownership test starts a second PHP process and checks for a lock wait in `information_schema.INNODB_LOCK_WAITS` and `INNODB_TRX`. It requires `proc_open` and permission to inspect those tables. The test fails if it cannot observe the lock wait. It passes connection details through standard input and removes its temporary event files.

To regenerate the two OpenAPI copies and the Build 3 Postman collection, run `php bin/update-build3-contract.php`. Keep credentials and tokens in local Postman variables. Run the format matrix against disposable data because it creates and cancels reservations.

## Demonstration sequence

1. From the reviewed commit, install locked dependencies and prepare the isolated synthetic database. Record exact SHA/runtime and check that configured live data was not touched.
2. Log in through `/login`, GET `/api/v1/session`, set your cart, POST `/api/v1/orders/quote`, review the returned totals, then POST `/api/v1/orders` with only that token. Read the resulting order. This is course/demo checkout; it does not charge real payment.
3. POST a reservation using the documented fields and tomorrow's date. Use a separate customer cookie jar to attempt GET/PUT/DELETE of the original ID; expect 404, then verify the original owner can still read it. Show customer catalogue writes denied with 403 and missing session denied with 401.
4. Show bounded/filter-preserving collections, the nine format pairs, location games and outing. Label forced weather failure as synthetic. Demonstrate full-capacity 409 or injected rollback via the test suite and inspect the retained synthetic SQL rows.
5. Run suites and attach the reports. Record independent peer results against the chosen SHA. Do not present the generated Postman collection as an executed run.

## Deployment checklist

The recorded tests ran locally. For a deployment, point the web server at `public/`, configure HTTPS and the application URL, disable debug output, and keep settings and backups outside the document root. Check session cookies, rewrite rules, email links and logs on the target server.

Record the deployed URL, commit, reviewer, test results and rollback destination. Repeat the four Build 1 reads, sign-in and sign-out, role and ownership checks, a write with readback, the three response formats and the weather fallback.
