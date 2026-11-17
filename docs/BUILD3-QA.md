# Build 3 QA and partner handoff

Snapshot: uncommitted changes based on `1af0f6c6bfd6ea5db9eef2151eb5e0e2683ceeb8`, `build3`. Test evidence concerns the working tree, not a submitted commit. Independent human review and peer sign-off: pending. User-reported manual checks are recorded separately below.

## Executed checks

See machine-readable [SQLite](responses/build3-sqlite.json), [MariaDB](responses/build3-mysql.json) and [real HTTP](responses/build3-http.json) reports for final counts. Do not combine overlapping Build 2 checks more than once. The 453-check application suite and retained catalogue/schema/representation suites were also executed. The full representation suite includes the 48 Build 2 checks; the admin API suite repeats those same 48 and adds 23.

The earlier full regression on November 14, 2026 is recorded in [command output](responses/build3-regression.txt) and [exit-code summary](responses/build3-regression.json). Every command below exited 0 on that earlier snapshot; the newer reservation correction and affected-suite rerun are recorded separately below:

| Command | Saved result |
|---|---:|
| `php tests/run.php` | 453 checks |
| `php tests/representations.php` | 48 baseline + 43 representation checks |
| `php tests/admin-games-api.php` | Same 48 baseline + 23 admin checks |
| `php tests/game-columns.php` | 17 checks |
| `php tests/genre-codes.php` | 9 checks |
| `php tests/build3.php` | 219 SQLite checks |
| `php tests/build3.php --mysql` | 219 MariaDB checks |
| `php tests/build3-http.php` | 42 HTTP checks |

The member/HTTP JSON reports include SHA-256 hashes of the relevant source, contract and test files. Their base commit identifies the starting point only; the hashes identify the tested uncommitted contents. The retained relational fixture is named in the MariaDB report. No configured application database was reset. Counts across suites overlap and are not presented as a unique-check total.

Member matrix tests use synthetic people, addresses, accounts and carts. They run all nine Content-Type/Accept pairs through reservation create/update/read/cancel, cart update and order quote/confirm/read, with SQL verification. A focused schema checker validates required fields, scalar/container types, enums, patterns, oneOf and forbidden fields against the implemented OpenAPI; it is not a full external OpenAPI conformance certification. XML responses are parsed and their typed values checked against the same semantic response schema. Error responses, pagination validation and the shared policy headers are checked too.

The rollback trigger and forced weather failure are explicit test doubles. Sequential full-capacity/duplicate tests are not simultaneous race tests. MariaDB evidence uses its own schema and real InnoDB transactions; HTTP tests use SQLite and the real public entry point with separate cookie sessions. These automated reports do not establish manual Postman/browser execution. User-reported Postman observations are recorded separately below; no Newman execution, independent peer approval, load testing, live provider success or deployment validation is claimed.

## User-reported manual Postman results — November 14, 2026

Execution date and timezone confirmed by the user: **November 14, 2026, America/Toronto**. The user subsequently checked the actual HTTP status codes in Postman and confirmed that they matched the expected codes for **all performed checks listed below**. These are **user-confirmed manual observations**, not requests executed or independently inspected by the assistant. The YAML reservation read was explicitly confirmed as **200 OK** from the user's screenshot; the screenshot has not been inspected by the assistant. Other numeric codes were not individually transcribed in the user's confirmation, so their verification is recorded as “user-confirmed: matches expected” without inventing numeric response values.
| Case | User-reported observation | Manual HTTP status verification |
|---|---|---|
| Original GET | Expected response body | User-confirmed: matched expected |
| Missing item GET | Expected missing-item response body | User-confirmed: matched expected |
| Filtering and pagination | Expected filtered and paginated response bodies | User-confirmed: each matched expected |
| Reservation create | Reservation created; expected response body | User-confirmed: matched expected |
| Reservation read | Expected reservation response body | User-confirmed: matched expected |
| Reservation update | Expected updated reservation response body | User-confirmed: matched expected |
| Reservation cancel | Expected cancellation result | User-confirmed: matched expected |
| Reservation JSON output | Expected JSON response body | User-confirmed: matched expected |
| Reservation XML output | Expected XML response body | User-confirmed: matched expected |
| Reservation YAML output | Expected YAML response body; user confirmed status from screenshot | **200 OK** |
| Cross-user reservation GET | Access denied | User-confirmed: matched expected |
| Cross-user reservation PUT | Access denied | User-confirmed: matched expected |
| Cross-user reservation DELETE | Access denied | User-confirmed: matched expected |
| Original owner's reservation readback after denied attempts | Reservation unchanged | User-confirmed: matched expected |
| Order quote | Expected quote response body | User-confirmed: matched expected |
| Order confirm | Expected confirmation response body | User-confirmed: matched expected |
| Order read | Expected order response body | User-confirmed: matched expected |
| Repeat order confirmation | Same confirmation returned; stock reduced only once, **12 to 11** | User-confirmed: matched expected |
| Cross-user order read | Access denied | User-confirmed: matched expected |
| Administrator client session API while signed in as customer ID 2 | `GET /api/v1/client-session` denied; this was an API operation, not a website page | User-confirmed: matched expected |
| Missing CSRF | Request denied | User-confirmed: matched expected; operation not specified |
| Missing login | Request denied | User-confirmed: matched expected; operation not specified |

This manual report covers JSON/XML/YAML **output observations only**. It does **not** establish that the nine independent Content-Type/Accept input/output combinations were manually run. Nine-pair coverage remains automated evidence. No credentials, session cookies, CSRF values or checkout tokens are stored in this record; the repeated-confirmation observation records behavior without the token or confirmation value. Status verification for the listed performed checks is now user-confirmed. No additional or unperformed test is marked complete, and this report does not substitute for independent peer review or deployment validation.

## Defect and correction record

| ID | Finding | Correction / verification |
|---|---|---|
| B3-D01 | XML output converted an empty JSON object into an array | Decode JSON as objects before typed XML encoding; regression asserts an object root |
| B3-D02 | Empty OPTIONS preflight entered the XML/YAML JSON decoder | Exclude preflight and bodyless statuses from representation encoding; dispatch and full-entry HTTP checks cover every Accept type |
| B3-D03 | Application logs included resource identifiers in raw paths | Redact the versioned API path; synthetic credential/body/query/identifier markers absent from captured application logs |
| B3-D04 | Initial application test run could not create Wampoon sessions | Environment override proved original 453 checks pass; CLI harness now uses OS temp session storage |
| B3-D05 | Local vendor folder lacked the already locked Symfony YAML package | Composer install restored locked YAML 7.4.22; matrix and existing YAML regressions rerun |
| B3-D07 | A controller ownership pre-read was followed by an ID-based reservation editor | PUT no longer authorizes from the controller read. The owned writer checks ownership with `SELECT ... FOR UPDATE` inside the MariaDB transaction and scopes its UPDATE by owner. A deterministic reassignment regression returns 404 and verifies exact row/slot preservation on SQLite and MariaDB, followed by successful editing by the new owner |
| B3-D06 | Planned member APIs and location-games read were absent | Added owned operations and contract/requests; cross-user, denied mutation, SQL readback, capacity, order retry and rollback checks |

The initial blocked-account test fixture used an array union that kept the existing blocked=false value. The fixture was corrected to replace the value before the successful runs; this was a test setup error, not an authentication bypass.

## Shared-file and partner handoff

Review route additions in `public/index.php`, `ApiPolicy.php`, `CatalogApiController.php` and both OpenAPI copies before combining changes. Do not replace or undo partner work. Existing transaction models, weather services and browser clients were preserved. New member contracts are available to clients at `/api/v1/session`, `/cart`, `/reservations`, `/orders`, `/orders/quote` and `/locations/{id}/games` under the same API prefix. Session cookies and X-CSRF-Token are required for writes; no bearer mechanism or cross-origin credentialed CORS was introduced.

Partner integrity review: exercise simultaneous last-item checkout, same-slot booking, administrator stock changes versus checkout, reservation ownership reassignment versus customer PUT, transaction deadlocks/retries and rollback against MariaDB with independent connections. The new API reuses existing model locks/transactions; passing sequential tests does not establish all those race properties.

For B3-D07, the test deliberately schedules ownership reassignment while PUT reads its request body, before the writer begins. On MariaDB, a second connection commits that reassignment. This reproduces the stale-ownership window deterministically; it is not an unscheduled parallel stress test. The writer then checks the current owner in its transaction and rejects the old owner without deleting/replacing any slots. The test also directly calls the writer with a wrong owner and checks rollback on a full-slot move.

The subsequent review correction guards rollback with `inTransaction()` and preserves the original exception even if rollback itself fails. Capacity mapping now occurs only around the slot INSERT: MariaDB duplicate-key error 1062 (the slot primary key), or SQLite's exact slot-key uniqueness failure. Other integrity failures propagate as safe internal errors, rather than being mislabeled fully booked. Synthetic MariaDB triggers test an unrelated duplicate on the reservation UPDATE, a foreign-key error on slot INSERT, a duplicate slot claim and a deadlock-shaped error. These injected faults are not real deadlock/retry or scarcity-race tests.

A separate simultaneous ownership-change regression now uses two PHP processes and independent MariaDB connections. One transaction holds an uncommitted owner reassignment while the other calls the real member writer. The harness confirms the worker's lock wait through `INNODB_LOCK_WAITS` before committing reassignment; the worker then rejects the stale owner and exact row/slot snapshots remain unchanged. This tests that specific overlap; broader schedules, simultaneous scarcity and deadlock recovery remain outstanding. An initial harness attempt failed because Windows pipe reads delayed event observation; switching to a temporary event file corrected the harness. No pass is attributed to that failed attempt.

The ownership-only affected-suite results are saved in [reservation retest output](responses/build3-reservation-retest.txt) and [exit codes](responses/build3-reservation-retest.json). Those and the earlier full regression transcript are historical; see the newer date/HEAD correction below for the current source and results.

That ownership-only retest exited 0 for all three commands: SQLite member suite **219**, MariaDB member suite **232**, real-HTTP suite **42**. MariaDB includes the four injected-error cases and the observed simultaneous ownership-change test; SQLite does not claim that MariaDB-only coverage.

## Malformed-date, HEAD and parsed-log correction

Member reservation POST/PUT now rejects malformed dates before invoking PHP's date parser: exact `YYYY-MM-DD` syntax plus a calendar round trip is required. Invalid body dates return structured 422 and invalid collection dates return 400, including embedded NULs. Existing date-range/future-time rules remain in the booking model. Regression snapshots verify rejected dates do not change reservations or slots. XML cannot represent NUL in a valid XML 1.0 message; NUL field-validation tests therefore use JSON/YAML, while valid XML containing malformed dates is tested separately.

HEAD follows GET's identity, ownership, query and lookup rules without requiring CSRF. The policy negotiates the corresponding representation and retains its headers, then removes the body for both success and failure. Dispatch tests and real HTTP cover session, cart, reservation/order collections and items, all three formats, missing identity, cross-user denial and malformed dates. HTTP also checks the original game GET/HEAD 200/404 paths and unsupported representation 406. Curl uses its HEAD mode; dispatch checks independently assert the application response stream is empty.

`safeLogSample` in both member JSON reports is an actual parsed object, selected from captured application logs using the response's request ID. Assertions require only the five allowed fields, the redacted API path, and the actual response status. The sampled unknown-query request returns 400; query markers, resource identifiers, credentials and bodies are absent from the captured logs. The first run used an incorrect hard-coded 404 assertion and failed; [that failed attempt is preserved](responses/build3-date-head-first-attempt.txt). The assertion now compares the logged status to the verified 400 response. No pass is claimed for the failed attempt.

The final [command transcript](responses/build3-date-head-retest.txt) and [exit-code record](responses/build3-date-head-retest.json) show all four commands exited 0: application **453**, SQLite **271**, MariaDB **284**, real HTTP **85**. Current member/HTTP reports include source hashes. MariaDB retained the observed simultaneous ownership-change test. Counts overlap and are not combined into a unique-test total.

The subsequent Wampoon URL correction changed the OpenAPI server list and Postman defaults, with no runtime application code change. The saved runtime-test fingerprints retain the earlier OpenAPI hash; only `docs/openapi.yaml` differs among their fingerprinted files. Generated-file parsing, reference resolution and repeatable regeneration were validated after the URL correction. No new runtime-suite execution or replacement test hash is claimed for that configuration-only edit.

No Composer script, metadata, dependency or generated Composer file was edited during this correction; no Composer refresh was needed. [Before/after hash verification](responses/build3-composer-preservation.json) covers `composer.json`, `composer.lock` and the generated files in `vendor/composer`, including `installed.php`. The existing Composer diff against HEAD remains limited to the earlier targeted test scripts.

No existing shared model was changed: `ReservationModel.php`, `AdminModel.php`, `OrderModel.php` and `ProfileModel.php` remain identical to HEAD. The new `MemberApiModel::replaceReservation` locks the reservation row before deleting/replacing slots. Partner concurrency work must preserve that order or explicitly handle deadlocks with competing administrator edits. Review this new writer when merging concurrency work. Partner acknowledgment is pending; no direct conversation or approval is claimed.

## Review follow-ups, not completed fixes

Malformed-date and HEAD findings now have implementation and saved regression evidence as described above. Other simultaneous schedules, deadlock retry, provider and deployment validation remain pending. The earlier Composer description correction is historical; this correction preserved all Composer files byte-for-byte.

Partner composition/client review: complete arbitrary-location coordinates and explicit success/timeout/malformed/quota cases; verify normal booking/admin/shop/checkout pages on the integrated snapshot and decide whether the new member APIs need additional browser consumers. Do not claim live provider coverage from forced failure fixtures. Address entry in the member quote API is validated as manual structured input; it is not a claim of Google Places verification.

## Peer testing sheet (to fill, not fabricated evidence)

For each peer case record: exact commit; environment and database; account role; request with credentials redacted; expected status/body and SQL state; actual result; pass/fail; defect ID; owner; correction SHA and retest result. Required cases include original GET/pages, missing/invalid credentials, wrong role, cross-user access, CSRF, filters/sorting/pagination, nine format combinations, rejected mutation/state/logs, simultaneous integrity, and composite/provider/client workflows.

Peer findings are currently **not supplied**. Record further corrections and retests in the November 27, 2026 QA report. Prepare the December 2–4 demonstration and December 10 final report/user guide only after the integrated candidate and deployment checks are complete. Teacher access and LEA submission receipt require the authors' confirmation.





## Location-coordinate update — November 16, 2026

Implemented database-backed coordinates, support for location IDs beyond
1–3, coordinate validation, API saving/readback, and startup column upgrades.

Manual checks:
- Location ID 4 displayed a forecast.
- Missing coordinates displayed weather unavailable; availability still worked.
- Valid API update returned 200 and saved both coordinates.
- Invalid latitude returned 422; stored coordinates remained unchanged.
- Location read returned coordinates as numbers in XML.

Regression results:
- Application: 456 passed.
- Build 3 SQLite: 271 passed.
- Build 3 MariaDB: 284 passed.
- HTTP: 85 passed.

These existing suites do not establish complete automated coverage of the
new coordinate behavior or simultaneous last-stock/same-slot races.




## Booking recovery update

Booking retries MariaDB errors 1213 and 1205 up to three attempts.
Only duplicate slot claims trigger trying another table.
Other failures propagate after guarded rollback.

Verification:
- Application suite: 460 passed.
- MariaDB suite: 302 passed.
- Injected transient failures recover on attempt two.
- Injected persistent failures stop after three attempts without partial rows.

The ownership concurrency test intermittently failed while the worker
reported Statistics. After adding test-table ANALYZE before taking locks,
the latest run passed. Long-term stability remains unverified.

Injected retry errors are not evidence of a real two-transaction deadlock.

## Concurrent booking and checkout verification - November 16, 2026

This section supersedes the earlier pending status for the specific scarcity
schedules below. It does not mark all concurrency or release work complete.

The user executed the MariaDB suite locally and supplied its successful
325-check output. The subsequent HTTP regression passed 85 checks, also
confirmed by the user's command-output screenshot. These concern the current
working tree, not a frozen release or deployed site. The application suite
passed 460 checks after the checkout recovery change.

Two-process MariaDB tests observed both workers waiting on the parent
transaction before releasing the database lock, then verified:

- Last table: one booking succeeds; the other reports fully booked.
- Last item: one order succeeds; the other reports out of stock.
- No losing partial reservation or order remains.
- Stock ends at zero; the losing customer's cart is preserved and the winner's
  cart is cleared.
- Repeating the winning checkout returns the same confirmation without
  decrementing stock again.

The booking test temporarily claims the exact last slot in an uncommitted
transaction, then rolls that claim back to release the workers. The checkout
test locks the last-stock game row until both independent customers have
reviewed quotes and are observed waiting. It exercises OrderModel::place
without prior checkout holds; simultaneous hold acquisition remains a separate
untested schedule. All fixtures use the isolated synthetic MariaDB schema.

The first checkout attempt exposed MariaDB error 1020 in the losing worker
instead of a domain stock conflict. Checkout now retries MariaDB errors 1020,
1205 and 1213 up to three attempts after rollback, retaining the original
idempotency token and reviewed fingerprint and rechecking stock on each attempt.
The subsequent 325-check run passed. Dedicated injected checkout retry-limit
tests are not claimed by this result.

Earlier lock-observation failures showed running workers while monitoring
reported no transactions. Both concurrency helpers polled every 50 ms;
InnoDB's transaction/locking snapshot requires more than 100 ms idle between
reads to refresh. Polling now uses 250 ms, retaining the actual lock-wait
assertions. Booking then passed 311 checks; after checkout recovery, the full
MariaDB suite passed 325. Earlier failures remain historical evidence rather
than passing results; ANALYZE alone was not established as the full correction.

Source: https://docs.oracle.com/cd/E17952_01/mysql-5.7-en/innodb-information-schema-internal-data.html

Tests: tests/build3-booking-concurrency.php, tests/build3-booking-worker.php,
tests/build3-checkout-concurrency.php and tests/build3-checkout-worker.php.
The evidence hash list now includes these helpers and OrderModel.php.

These results cover the tested schedules, not a load test or every possible
concurrent operation. Administrator stock edits versus checkout, simultaneous
hold acquisition, broader deadlock schedules, provider-failure coverage,
independent peer review and deployment/release validation remain outstanding.

## Weather-provider transport verification - November 16, 2026

The user ran `tests/weather-provider.php` and supplied a screenshot showing
65 passing checks. The saved report is [weather-provider.json](responses/weather-provider.json),
including case timings and SHA-256 hashes of the tested weather service,
composite controller, fixture and runner. The runner uses an isolated SQLite
database and starts its own loopback HTTP provider; it does not load the local
application database configuration or call Open-Meteo.

The production cURL transport, response-size limit, status handling, JSON
decoding and forecast mapping are exercised against controlled HTTP responses:

- Valid forecast, including stored coordinates for a new location beyond IDs 1-3.
- Malformed JSON, absent forecast values and invalid response structure.
- HTTP 429 quota response and HTTP 503 provider outage.
- A response exceeding the one-megabyte limit.
- A nine-second fixture delay, cut off near the configured eight-second timeout.

Each failure keeps the local location in a degraded composite response, returns
no invented weather, and preserves usable availability, booking and cancellation.
This is real HTTP against a synthetic upstream, with direct dispatch of the
composite controller. It is not a claim of live Open-Meteo quota exhaustion,
real provider outages or deployed browser testing. The earlier ID-4 browser
forecast remains separate user-observed live-path evidence.

These results supersede the earlier pending status for controlled provider
failure coverage. Broader administrator/checkout and hold-acquisition schedules,
dedicated checkout retry-limit tests, peer review, clean-checkout reproduction
and release/deployment validation remain outstanding.

## Representation/SQLite retest and release-path correction

User-supplied command-output screenshots confirm the representation suite
passed 43 checks, followed by 271 Build 3 SQLite checks on November 16, 2026.
The SQLite report was regenerated against the updated shared models and test
helpers. The 422/404 request log entries are expected rejection cases, not
failed assertions. These results are not added to other overlapping suite counts.

Release review found obsolete E:/Wampoon runtime paths, a missing
C:/ProgramData Composer launcher, and TableQuest-build3 URL defaults. The release
instructions now use the observed E:/eCommerce/Wampoon installation and existing
composer.bat launcher; the contract generator now targets /TableQuest/public.
Regenerating the contracts changes the OpenAPI fingerprints recorded by earlier
runs without changing runtime behavior. Earlier reports remain historical
evidence; no replacement runtime-suite run is implied by this URL correction.
