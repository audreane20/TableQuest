# Build 3 manifest — implementation and verification snapshot

Repository: https://github.com/audreane20/TableQuest. Shared branch: `build3`.
Inspected base commit: `1af0f6c6bfd6ea5db9eef2151eb5e0e2683ceeb8`.
This packet describes **uncommitted working-tree changes** on that base. It is not a frozen/submitted release candidate. No commit, push, tag, teacher-access check, LEA submission or deployed validation is claimed.

Authors: Kiara Bartuccio and Audréane Deschênes. Assistant implementation assistance; human contributor/reviewer sign-off remains pending. Build 2 baseline: [manifest](BUILD2-MANIFEST.md). Existing GET routes and pages remain in place.

| ID | Requirement / change | State and evidence | Remaining work / ownership |
|---|---|---|---|
| B3-01 / B2-01 | Preserve existing reads/pages | Existing 453-check application suite, catalogue/API suites and full-entry-point HTTP regression executed; original bare games array preserved | No claim of a fresh human browser review of every page |
| B3-02 / B2-02 | Complete planned reservation and order operations | Added owned reservation GET/list/POST/PUT/DELETE; own order GET/list; cart GET/PUT; quote POST then order POST; planned location-games GET | Archived planning draft field names/statuses were superseded by the implemented contract. No arbitrary client `userId` is accepted. Order creation consumes the signed-in cart through a reviewed quote, rather than accepting client prices or an owner ID |
| B3-03 / B2-03 | Collection controls | Owned SQL counts, bounded SQL pagination, date/status filters, preserved links, stable descending IDs; existing game/location controls retained | Offset drift remains possible. Location catalogue collection and location-games membership read materialize rows; no large-dataset performance claim |
| B3-04 / B2-04, B2-07 | Identity/roles/CSRF/ownership | Existing password-hashed cookie login retained. New customer session/CSRF bootstrap; no role or owner from payload. Cross-user resources return 404; absent identity 401; role/CSRF denial 403. Real separate-cookie HTTP checks included | Production HTTPS/cookie/reverse-proxy configuration still needs deployed verification. Partner concurrency changes must preserve these checks |
| B3-05 / B2-05 | JSON/XML/YAML and safe middleware | Automated tests exercise nine input/output pairs for reservation CRUD, cart and quote/confirm order flow. Actual response schemas checked against OpenAPI. XML empty objects fixed; empty OPTIONS no longer decoded as JSON; application JSON logs redact path identifiers and omit bodies/secrets; no-store on API responses | User confirms the performed manual JSON/XML/YAML output checks returned their expected statuses; YAML was explicitly reported as 200 OK. No manual nine-pair matrix is claimed. Multipart game image upload remains the documented exception. Unversioned form routes retain their formats. Web-server/proxy logs require separate deployment review |
| B3-06 | Integrity/recovery | Latest MariaDB suite: 325 checks, including observed two-process last-table and last-stock waits, one-winner SQL verification, losing-cart preservation and idempotent checkout retry. Booking transient/exhausted retry injection and guarded rollback added; application suite: 460 checks; HTTP regression: 85 | Administrator stock edits versus checkout, simultaneous hold acquisition, dedicated checkout retry-limit tests and broader real deadlock schedules remain unverified. See the current QA appendices for historical failures and polling correction |
| B3-07 / B2-06 | Composition and practical consumers | Stored coordinates, location IDs beyond 1-3, API validation/save/readback and column upgrades implemented. ID-4 browser success and missing-coordinate fallback observed. Local provider transport suite: 65 checks covering success, malformed/missing/invalid data, 429, 503, oversized responses and actual timeout; booking/cancellation remain usable | Provider transport cases use a real local HTTP fixture, not live provider outages or actual quota exhaustion. Peer review and deployed client/provider behavior remain pending |
| B3-08 | Contract/requests/evidence | Synchronized root/docs OpenAPI; separate Build 3 Postman collection; machine-readable SQLite, MariaDB and HTTP results; user-reported manual Postman checks recorded in the earlier Build 3 QA notes for November 14, 2026 (America/Toronto) | User checked the actual Postman statuses and confirmed that all listed performed manual checks matched expectations; YAML was explicitly reported as 200 OK. Other numeric statuses were not individually transcribed. No manual nine-pair matrix, Newman run or independent peer approval is claimed; the reported screenshot has not been inspected by the assistant |
| B3-09 | Release/deployment packet | [Reproduction and deployment procedure](BUILD3-RELEASE.md); [D4 QA evidence](D4-EVIDENCE.md) | Reviewed final commit SHA, clean checkout reproduction, actual deployment URL/configuration, teacher access and submission receipt remain outstanding |

## Coordination boundaries

### Current implementation update - November 16, 2026

The current working tree extends the earlier member-API snapshot: shared
ReservationModel.php and OrderModel.php now include rollback/retry corrections;
Weather.php has a transport seam used by local HTTP tests; location controllers,
LocationModel.php and Database.php support stored coordinates and both existing
location storage layouts. Review these files together with the generated
contracts and tests when handing off to the partner. No commit, push, merge or
deployment is claimed.

Latest evidence: [325-check MariaDB report](responses/build3-mysql.json),
[85-check HTTP report](responses/build3-http.json), and
[65-check local provider report](responses/weather-provider.json).
The 460-check application result and manual observations are recorded in
[the D4 QA evidence](D4-EVIDENCE.md). Counts overlap; they are not a unique-check total.
The SQLite suite was subsequently rerun by the user: 271 checks passed on
November 16, 2026. The representation suite also passed 43 checks. Compare
source hashes before attributing any saved result to later source edits.

### Earlier implementation snapshot (historical boundaries)

New files `MemberApiController.php` and `MemberApiModel.php` isolate member API work. Shared edits are limited to route registration in `public/index.php`, `ApiPolicy.php`, `CatalogApiController.php`, contract copies, Composer test commands and a test-harness hook. Existing `ReservationModel`, `AdminModel`, `OrderModel`, `ProfileModel`, `Weather`, booking scripts, checkout scripts, client and templates were not edited.

The member API reuses existing checkout/cart/booking/cancellation models. Reservation PUT has a separate owned writer in MemberApiModel: it checks ownership under a MySQL row lock inside the transaction, updates with an ownership predicate, and rolls back slot replacement on failure. PUT no longer authorizes from a controller pre-read. Rollback is guarded and cannot mask the original exception; only duplicate claims at the slot INSERT are translated into fully booked. Alongside deterministic stale-owner checks, a two-process MariaDB regression now confirms an actual InnoDB lock wait during uncommitted ownership reassignment, then verifies stale-owner rejection and unchanged row/slots after commit. See the [latest affected-suite results](responses/build3-date-head-retest.txt) and [D4 QA evidence](D4-EVIDENCE.md). Other concurrent schedules and deadlock recovery remain pending; no general concurrent stress-test completion claim is made.

No existing shared model changed. The new member writer's row-before-slot lock order is documented for the partner in the QA handoff; partner acknowledgment remains pending. Malformed-date and HEAD corrections now have [saved rerun evidence](responses/build3-date-head-retest.txt): application 453, SQLite 271, MariaDB 284 and HTTP 85 checks. The parsed redacted `safeLogSample` is in both member reports. [Composer preservation hashes](responses/build3-composer-preservation.json) confirm metadata, dependencies and generated files were unchanged during this correction. Other review/deployment requirements remain pending.

## Build 2 remainders carried forward honestly

Broader ownership QA now has focused automated evidence. Planned reservations/orders/location-membership routes now have implemented contracts. Stored-coordinate weather, controlled HTTP provider failures and specific simultaneous scarcity schedules now have the evidence described above. Broader performance/security review, other concurrent schedules, independent peer review and release/submission remain pending. Menus, user administration and other README product ideas are not represented as newly implemented versioned APIs merely because they appear in product scope.

The November 27 QA report should contain subsequent defects, corrections and retests against the chosen snapshot. Plan the demonstration for December 2–4 and final report/user guide for December 10, 2026. These are supplied milestones, not completed submissions or scheduled automations.
