# Build 3 setup and demonstration

Follow the [setup instructions](../README.md) first. We used PHP 8.5.1, MariaDB 11.8.5 and SQLite 3.49.2. To repeat a run, check out the version in a separate folder and save its commit ID with `git rev-parse HEAD`.

Run these commands from `Wampoon/htdocs/TableQuest`. If the project is elsewhere, set `$wampoon` to the Wampoon folder.

```powershell
$wampoon = (Resolve-Path ../..).Path
$php = "$wampoon/apps/php/php.exe"
$phpFlags = @('-d', "extension_dir=$wampoon/apps/php/ext", '-d', 'browscap=')
& $php @phpFlags "$wampoon/apps/composer/composer.phar" install --no-interaction --prefer-dist
```

The local Wampoon site runs at `http://localhost/TableQuest/public/`. Update the Postman base URL if the folder or port changes.

## Configuration and schema

For a new installation, copy `config.example.php` to `config.local.php`. Set `dsn`, `db_user`, `db_password`, `app_url` and the time zone. Keep this file private and disable email for sample accounts. If you already have data, back it up and follow the [migration steps](SCHEMA.md) before changing the schema.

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
& $php @phpFlags tests/build2.php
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

To regenerate the OpenAPI file and the Build 3 Postman collection, run `php bin/update-build3-contract.php`. Keep credentials and tokens in local Postman variables. Run the format matrix against disposable data because it creates and cancels reservations.

## How to demo Build 3

1. Run `composer install` and prepare a separate test database. Record the commit and PHP version. Check the database name before adding sample data.
2. Sign in at `/login`, call `GET /api/v1/session` and add a game to the cart. Send `POST /api/v1/orders/quote`, check the total and send only the returned token to `POST /api/v1/orders`. Look up the order by its confirmation code. No money changes hands.
3. Book a table for tomorrow. Use a second customer session to try to read, edit and cancel the first customer’s booking. All three requests should return 404. Check that the first customer can still see the booking.
4. Try to edit a game as a customer and expect 403. Sign out and repeat the request to check for 401.
5. Follow a page link and check that the filters stay in place. Try the [nine format combinations](REPRESENTATIONS.md), list the games at one café and show the patio forecast. Explain when the test simulates a weather outage.
6. Show a full booking slot returning 409 or a failed transaction rolling back. Check the test rows afterwards. Attach the run reports and the peer results for the same commit. The Postman collection on its own only shows the requests.

## Deployment checklist

The recorded tests ran locally. For a deployment, point the web server at `public/`, configure HTTPS and the application URL, disable debug output, and keep settings and backups outside the document root. Check session cookies, rewrite rules, email links and logs on the target server.

Record the deployed URL, commit, reviewer, test results and rollback destination. Repeat the four Build 1 reads, sign-in and sign-out, role and ownership checks, a write with readback, the three response formats and the weather fallback.
