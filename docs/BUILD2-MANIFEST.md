# Build 2 manifest

## Snapshot and scope

Branch: `build2-deliverable`

Starting branch: `lab7-client-updated`

Starting commit: `3bfed1438b41856824984b6d4cd4c4a85733e550`

Initial Build 2 commit: `0a04e4c3dff758082b24f5e522b7f2e1f268dba6`

Repository: https://github.com/audreane20/TableQuest

Local testing folder:
`E:\Wampoon\htdocs\TableQuest-build2-deliverable`

Final submitted commit SHA: pending transfer, review and commit of the local fixes.

Record the final SHA using `git rev-parse HEAD` from the Git checkout. Do not silently move a submitted release tag.

This increment covers games and locations CRUD, collection controls, JSON/XML output, and a location/weather composite consumed through JavaScript. Existing reservation and checkout workflows remain supported. Other planned API resources are not claimed complete.

## Seven requirements

| ID | Requirement | Implemented evidence | Status / limits |
|---|---|---|---|
| B2-01 | Keep the first flow working | Original game-list array and individual GET retained. Populated list, existing game, missing game and empty list tested locally in Postman. | Original retrieval cases passed locally. Earlier Build 1 automated HTTP checks passed on isolated SQLite. |
| B2-02 | Expand domain operations and pages | Games/locations POST, PUT, PATCH, soft DELETE and readback; client creation/editing/deletion controls. | Game workflow verified locally in Postman. Locations covered by automated checks. Full browser editing workflow remains to be manually verified. |
| B2-03 | Deliver deferred collection behavior | Name/genre filtering, allowlisted sorting, unique ID tie-breaker, bounded inputs and query-preserving pagination links. | Filtering, sorting, next-page navigation, last-page boundary, beyond-end results, empty results and invalid limit tested locally. Processing currently loads rows before filtering/paging in PHP. |
| B2-04 | Shared policy, errors and logging | ApiPolicy middleware, validation, safe errors, request IDs, structured logs, prepared SQL values and allowlisted identifiers. | Local tests confirmed safe 404 errors, 400/422 validation failures and matching response/log request IDs. Full security/performance audit remains unfinished. |
| B2-05 | Representation and negotiation work | JSON input; JSON/XML output; Accept negotiation; Vary; 406/415 responses. | JSON/XML values compared locally. Unsupported output/input tests passed. YAML output and XML/YAML input remain unfinished; confirm their schedule against the agreed scope. |
| B2-06 | Composite service and consumer | /api/v1/outing combines database locations and Open-Meteo; JavaScript consumer; timeouts, response-size limit and degraded-response policy. | Live weather, invalid location and controlled upstream failure verified locally. Successful output from the browser outing form reported by Kiara. |
| B2-07 | Security preparation and progress evidence | Role/session/CSRF documentation, OpenAPI, Postman requests, manifest, test reports and demonstration guide. | Admin writes, incorrect CSRF and anonymous denial tested locally. Automated suites passed. Final Git snapshot, human review, teacher access and LEA submission remain pending. |

## Changes since Build 1 / Lab 7

The Lab 7 client is retained and extended with creation, deletion, sorting and composite-resource consumption.

Bare `GET /api/v1/games` retains the original Build 1 array response. Requests containing documented collection parameters return `metadata`, `data` and navigation `links`.

Added POST and soft DELETE operations for games and locations, plus individual-location retrieval. The existing update handler was extended to support creation while retaining its authentication and validation checks.

Added shared API response negotiation, safe errors, request IDs and structured logs.

Added reproducible locations-table setup and an explicit sample-location seed command. Existing records are preserved. Normal HTTP requests do not automatically reseed sample data.

Added a composite endpoint combining a database location with an external weather forecast. If weather fails, the endpoint retains local location information and explicitly identifies the missing forecast.

Updated OpenAPI, endpoint documentation, Postman requests and automated tests.

## Reproduction and configuration

See `BUILD2-GUIDE.md` for the setup and demonstration sequence. Its instructions must also be reconciled with the local compatibility fixes recorded below.

No new Composer dependencies were added.

### Local environment

- Windows and PowerShell.
- Wampoon PHP 8.5.1.
- Wampoon database services for the normal application.
- PDO MySQL for a configured MySQL connection.
- PDO SQLite for isolated fixtures and automated tests.
- cURL for external weather requests.
- SimpleXML for automated XML comparisons.

The normal application uses the connection in `config.local.php`. Confirm its database name, port and credentials match the intended database.

The automated tests use isolated SQLite databases and do not establish complete MySQL compatibility.

Keep local credentials, session files and runtime databases out of Git.

### Database setup

For a fresh MySQL setup, import `db/tablequest-phpmyadmin.sql`.

Do not reimport the schema over an existing working database merely to update the project. Back up existing data before migration.

Run:

`php bin/build2-migrate.php`

This prepares the locations table and inserts the three sample locations only when that table is empty. Existing games, users, orders, reservations and nonempty locations are preserved.

Only when an empty demonstration games table needs sample data, run:

`php bin/seed-games.php`

### Wampoon server command

From the project root:

& 'E:\Wampoon\apps\php\php.exe' -d 'extension_dir=E:\Wampoon\apps\php\ext' -d 'browscap=' -d 'curl.cainfo=E:\Wampoon\apps\php\extras\ssl\curl-ca-bundle.crt' -d 'openssl.cafile=E:\Wampoon\apps\php\extras\ssl\curl-ca-bundle.crt' -S localhost:8085 -t public public/router.php

Use the actual PHP and certificate paths on another computer.

Keep the configured database service running during application testing.

### Main URLs

| Purpose | URL |
|---|---|
| Application | http://localhost:8085/ |
| Original demonstration page | http://localhost:8085/build1 |
| JavaScript API client | http://localhost:8085/client |
| Game collection | http://localhost:8085/api/v1/games |
| Individual game | http://localhost:8085/api/v1/games/1 |
| Administrator token | http://localhost:8085/api/v1/client-session |
| Composite endpoint | http://localhost:8085/api/v1/outing |

The composite requires `location`, `date` and `time` query parameters. Use a valid near-future date for live weather demonstrations.

## Test evidence

### Automated checks completed locally

| Suite | Result | Environment |
|---|---:|---|
| Existing project regression suite: tests/run.php | 451 passed | Isolated test data |
| Focused Build 2 suite: tests/build2.php | 48 passed | In-memory SQLite and fake weather |
| Full HTTP suite: tests/build2-http.php | 15 passed | Isolated SQLite fixtures, real HTTP session/routes and forced weather failure |
| Total across these local suites | 514 passed | Separate from the earlier Build 1 HTTP run |

The earlier Build 1 HTTP suite passed 38 checks in the implementation environment. This is not included in the 514 local checks above and is not claimed as a repeated local automated run.

The HTTP suite passed without the earlier startup, database-lock or curl_close deprecation messages after the local fixes.

### Manual Postman verification

Original retrieval:

- Populated list: 200 with an array.
- Existing individual game: 200.
- Missing individual game: 404.
- Empty fixture list: 200 with `[]`.

Game workflow:

- Administrator login and CSRF-token retrieval succeeded.
- POST created demo game ID 8.
- Separate GET retrieved the created game.
- PUT changed the name, price and stock.
- Separate GET confirmed the update persisted.
- PATCH changed stock while preserving other public fields.
- DELETE returned 204.
- GET after deletion returned 404.

Collections:

- Name filtering and ascending name sorting returned matching records.
- Pagination returned one game per page.
- Next-page navigation preserved the query.
- Last page returned `next: null`.
- Beyond-end page returned empty `data`.
- Unmatched filter returned 200 with empty `data`.
- Limit above 50 returned 400.

Shared policy and representations:

- Response request ID matched the structured server log.
- Unknown API route returned a safe JSON 404.
- JSON and XML contained matching game values.
- Unsupported Accept returned 406.
- Unsupported Content-Type returned 415.
- String supplied for integer stock returned 422.

Composite:

- Live forecast returned `status: available` and `degraded: false`.
- Invalid location returned 422.
- Controlled upstream failure retained local data and returned
  `weather: null`, `degraded: true` and an explicit warning.

Security:

- Incorrect CSRF token returned 403.
- Anonymous administrator-token retrieval returned 401.
- Anonymous write returned 401.

### Browser consumer

Kiara reported successful composite output after using the outing form at `/client`.

Preserve a screenshot showing the form and its returned result together.

This does not establish that every browser page or editing workflow was manually verified.

### Evidence files

- `docs/responses/build2-current.json`
- `docs/responses/build2-http.json`
- `docs/responses/build1-current.json` for the earlier Build 1 run

Preserve the local Postman examples and screenshots alongside these reports. Do not include passwords or session cookies in submitted evidence.

## Local compatibility fixes

The following fixes were made during Wampoon testing:

1. Corrected the PHP certificate paths through startup overrides so cURL could establish the live Open-Meteo HTTPS connection.
2. Removed the deprecated `curl_close($handle)` call from `src/Service/Weather.php`.
3. Passed `extension_dir` and `browscap` overrides to the child PHP server started by `tests/build2-http.php`.
4. Closed the HTTP test's SQLite setup query and released its database connection before starting the test server, resolving the observed database lock.
5. Removed the deprecated `curl_close($h)` call from `tests/build2-http.php`.

These fixes were made in the Wampoon project copy. Their transfer to the Git checkout, review and final commit remain pending until confirmed.

## Roles and ownership

Public visitors may read games, locations, controlled collections and the outing composite.

Customers use existing session-based ownership checks for their own account, reservations, cart and order history. They cannot perform administrator API writes.

Administrators may perform catalog/location writes and use existing administrative workflows.

The existing `/login` form establishes a cookie session. `/api/v1/client-session` returns a CSRF token only to an authenticated administrator.

Administrative writes require:

- A valid authenticated session.
- Administrator permission.
- A valid `X-CSRF-Token` header.

No new bearer-token authentication endpoint is claimed.

Browser and Postman sessions have separate cookie stores. The browser client uses same-origin authenticated requests. Wildcard read CORS does not grant authenticated cross-origin writes.

Customer-role write denial is covered by focused automated checks. A separate manual non-admin account demonstration is not recorded here.

## Task tracking and Build 3 work

| ID | Work | State | Target |
|---|---|---|---|
| B3-01 | Confirm the agreed representation matrix; complete required YAML output and XML/YAML input with parser/equivalence tests | Unfinished; confirm whether deferral matches the agreed scope | Scope review before submission; implementation according to agreed schedule |
| B3-02 | Audit roles, ownership, session expiry, CSRF, throttling, abuse limits and deployment settings across all pages/APIs | Focused checks passed; full audit unfinished | Build 3 |
| B3-03 | Add coordinate data and validation for arbitrary created/edited locations | Deferred | Build 3 |
| B3-04 | Improve SQL-level filtering/paging, concurrent update handling and offset drift behavior | Deferred | Build 3 |
| B3-05 | Reconcile remaining reservation/order/menu APIs and representations with openapi-planned.yaml and the agreed scope | Planned, not claimed complete | Build 3 |
| B3-06 | Transfer local fixes and reports to Git, review the diff and record the final submitted SHA | Pending confirmation | Before submission |
| B3-07 | Complete browser editing checks, preserve screenshots and confirm configured database details | Partially verified | Before submission / Build 3 QA |
| B3-08 | Confirm teacher access, actual reviewers, required external board updates and LEA receipt | Pending | Before submission |

This manifest contains an in-repository task/status table. No GitHub Project board update is claimed.

## Contributors and review

Project authors:

- Kiara Bartuccio
- Audréane Deschênes

This increment was prepared with assistant implementation assistance. Kiara performed the local walkthrough and reported the results recorded above.

Individual task assignments and human reviewer names must be recorded after actual review. No unperformed review is claimed.

Teacher access, a release tag and LEA submission have not been verified. A Git push alone is not proof of submission.

## Known limitations

Weather currently supports seeded location IDs 1–3 using fixed Montréal/Québec coordinate mappings. Newly created locations do not automatically receive weather coordinates.

The provider's forecast horizon differs from the 90-day reservation window. Dates outside the forecast horizon are identified explicitly. Unavailable forecasts are not fabricated.

POST, PUT and PATCH accept JSON bodies only.

Versioned responses support JSON and XML. A 204 response has no body. XML uses explicit type attributes; it is not an XML request-body parser.

YAML output and XML/YAML input remain unfinished. Their timing must be checked against the originally agreed coverage.

PUT updates the editable public fields while preserving other stored fields. It does not replace every internal field.

Games and locations use soft deletion. Existing bookings are not automatically cancelled when a location is soft-deleted.

Concurrent edits can overwrite one another. Offset pagination can drift when records change between requests.

Collection processing retrieves rows before filtering, sorting and paging in PHP. Bounded response sizes do not make the underlying database scan bounded.

The automated suites use SQLite. Their results do not establish complete MySQL compatibility, production readiness or a complete security audit.

The submitted Git snapshot must include the reviewed local fixes before it can be identified as the locally tested version.

## Website games update

The normal admin games page now consumes the versioned API. Games use separate
columns and a `game_locations` membership table. The games collection now uses
SQL-level filtering, sorting and bounded pagination. See GAME-COLUMNS.md for the
coordinated migration and checks. This supersedes earlier notes about JSON game
storage, the separate client being necessary for game CRUD, and loading all game
rows before filtering. The locations implementation and remaining representation,
weather and submission limitations above are not claimed resolved by this update.
