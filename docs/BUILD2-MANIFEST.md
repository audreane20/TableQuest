# Build 2 manifest

## Snapshot and scope

Branch: `build2-deliverable`, based on `lab7-client-updated` at `3bfed1438b41856824984b6d4cd4c4a85733e550`.
Repository: https://github.com/audreane20/TableQuest
Record the final submitted SHA using `git rev-parse HEAD`; do not silently move any submitted release tag.
Scope selected for this increment: games and locations CRUD, collection controls, JSON/XML output, and a location/weather composite consumed through JavaScript. Existing reservation/checkout pages remain supported; broader planned API resources are not claimed complete.

## Seven requirements

| ID | Requirement | Implemented evidence | Status / limits |
|---|---|---|---|
| B2-01 | Keep the first flow working | Original item 200/404, bare list array including [], `/build1`, 38 HTTP checks | Passed on isolated SQLite; local MySQL verification pending |
| B2-02 | Expand domain operations and pages | Games/locations POST, PUT, PATCH, soft DELETE, readback; `/client` forms | Automated checks passed; role + CSRF required for writes |
| B2-03 | Deferred collection behavior | Name/genre filtering, allowlisted sorting, ID tie-breaker, bounded page/limit, preserved links | Passed; in-memory processing over retrieved rows is a scale limitation |
| B2-04 | Shared policy, errors, logging | `ApiPolicy`, JSON errors, 400/401/403/404/406/415/422, safe 500, request ID, structured logs | Passed focused cases; full security/performance audit remains Build 3 |
| B2-05 | Representation and negotiation | JSON input; JSON/XML output; quality-aware Accept; Vary; 406/415 | Passed semantic consistency; YAML and XML/YAML request bodies deferred to Build 3 |
| B2-06 | Composite service and consumer | `/api/v1/outing`, DB locations + Open-Meteo; `/client` consumer; timeouts, 1 MiB cap, field checks, degraded local-data policy | Deterministic success/failure adapter checks passed; live network/provider check pending on local machine |
| B2-07 | Security preparation and evidence | Security map, OpenAPI, Postman, this manifest, regression results, demo guide | Role and CSRF rules implemented; human review and LEA submission pending |

## Changes since Build 1 / Lab 7

The Lab 7 client is retained and extended with create, delete, sorting and composite consumption. Bare `/api/v1/games` again uses the original Build 1 response array. Query-controlled collections return metadata/data/links. Added a non-destructive locations migration and explicit seed command: the Lab 7 code referenced locations without a reproducible schema setup. Existing game data and other application workflows are retained.

## Reproduction and evidence

See `BUILD2-GUIDE.md` for PHP/Composer/PDO/cURL setup, configuration names, MySQL import, migration, seeds, run commands, account/admin setup and Postman authentication. No new Composer dependencies. Tests ran with PHP 8.3.6, locked dependencies and SQLite. Evidence files record their own execution context.

- Existing suite: 451 checks passed (isolated SQLite; real emails/payment/provider calls not used).
- Build 1: 38 HTTP checks passed, populated and empty fixture servers; original response compatibility and database retrieval verified, modified row restored.
- Build 2: see `responses/build2-current.json` for executed focused checks and exact count.
- Full entry-point HTTP checks: 15 passed; see `responses/build2-http.json` (real cookie login and forced upstream failure).
- Browser rendering remains pending: browser binaries could not be downloaded in this environment. No browser pass is claimed.
- A live Open-Meteo request was attempted and unavailable here; local live verification remains pending.
- JavaScript syntax and PHP syntax checked.

## Roles and ownership

Public: game/location reads, controlled collection browsing and outing composite.
Customer: own reservations, profile, cart and order history using existing session ownership checks. No administrative API writes.
Administrator: catalog/location writes and existing admin workflows. Write requests require a valid logged-in admin session and CSRF token.
The existing `/login` form establishes a cookie session; `/api/v1/client-session` returns a CSRF token only for an admin. No bearer-token login endpoint is claimed. Credentialed writes use the same origin. Read CORS remains available; wildcard CORS does not grant authenticated cross-origin writes.

## Board and Build 3 work

| ID | Work | State | Target |
|---|---|---|---|
| B3-01 | YAML output and XML/YAML input coverage, all agreed routes; parser and equivalence tests | Deferred | Build 3, Nov 19 |
| B3-02 | Security audit of all pages/APIs: ownership/roles/session expiry, CSRF, login throttling, abuse limits, deployment configuration | Incomplete | Build 3 |
| B3-03 | Coordinate data and validation for arbitrary created/edited locations, including changed city metadata | Deferred | Build 3 |
| B3-04 | SQL-level collection filtering/paging for scale, concurrent update conflict handling; check offset drift under writes | Deferred | Build 3 |
| B3-05 | Remaining agreed reservation/order/menu API resources and representations; reconcile `openapi-planned.yaml` with actual scope | Planned, not represented as done | Build 3 |
| B3-06 | Local MySQL regression, live provider evidence, teacher access, human review, LEA receipt | Pending local/team action | Before submission / Build 3 QA |

Owners: Kiara Bartuccio and Audréane Deschênes remain the project authors. This increment was prepared with assistant implementation assistance. Individual task assignment and human reviewer names have not been verified; fill them in after actual review. No GitHub Project board changes, teacher access, release tag, or LEA submission are claimed.

## Known limitations

Weather supports seeded location IDs 1–3 and their fixed Montreal/Quebec coordinate mapping. New city coordinates are not inferred. A provider outage gives local location data and an explicit warning, never fabricated weather. A live forecast may be unavailable or outside its horizon. The 16-day provider horizon and 90-day booking window differ intentionally.

POST/PUT/PATCH accepts JSON only. Versioned read/write responses and errors support JSON/XML; 204 has no body. XML is a typed representation, not a general XML input parser. Unversioned website endpoints retain existing contracts. Locations/game soft deletes preserve old references; existing bookings are not automatically cancelled. Concurrent edits can overwrite one another and offset pagination can drift during concurrent writes. Current collection processing loads rows before filtering; bounded response sizes do not make the underlying scan bounded.
