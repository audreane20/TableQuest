# Build 2 manifest

Repository: https://github.com/audreane20/TableQuest

Branch: `build2-deliverable`. Live project: `E:\eCommerce\Wampoon\htdocs\TableQuest`.

Website: http://localhost/TableQuest/public/

Use **BUILD2-WALKTHROUGH.md** for the complete website/Postman demonstration without terminal commands. The seven groups below organize the supplied course guide; they are not an additional grading rubric. Final submitted SHA, actual reviewers, teacher access and LEA receipt must be recorded after human review/submission.

| ID | Requirement | Implemented and tested | Limits |
|---|---|---|---|
| B2-01 | Preserve Build 1 reads | Database-backed individual/list GETs; original bare list array; existing, missing, populated and isolated empty checks | Original demonstration page retained |
| B2-02 | Broader operations and pages | Normal Admin → Games uses API POST/GET/PUT/PATCH/DELETE; full descriptions, memberships and photo workflow; soft removal preserves receipt history. Locations API CRUD also implemented | Locations do not have the same normal game editor workflow; test each submitted scope explicitly |
| B2-03 | Collections | Game filtering, allowed sorting with ID tie-break, bounded SQL pagination, preserved navigation, empty results and invalid-query checks | Offset pages may drift with concurrent changes; locations retain PHP-side collection processing |
| B2-04 | Common rules | ApiPolicy, safe structured errors/logging, request IDs, prepared values, allowed sort fields, validation and focused role/session/CSRF checks | Full security/performance audit belongs to remaining QA |
| B2-05 | Representations | JSON/XML/YAML input and output, bounded parsing, typed XML, Accept negotiation, Vary, 400/406/413/415/422 | Image upload remains multipart; unversioned routes keep their contracts; see REPRESENTATIONS.md |
| B2-06 | Composition and consumer | /api/v1/outing combines stored location and Open-Meteo. Normal booking page now consumes it; timeout/size limits and explicit degraded responses; controlled-failure HTTP evidence | Weather coordinates cover seeded IDs 1–3 only; forecast horizon shorter than reservation horizon |
| B2-07 | Security preparation and progress evidence | Existing administrator/session/CSRF controls; OpenAPI, Postman collection, schema, draw.io files, walkthrough and automated evidence | Human review, teacher access, external board updates and LEA submission not verified |

## Changes since Build 1

Added game/location mutations and collection behavior, shared API policy, representations and weather composition. The real admin game pages now exercise the API, including rich game details and uploads; a separate demo page is unnecessary for these writes. Games now use scalar SQL columns plus game_locations, rather than a JSON data column. IDs and historical orders are preserved. Custom category identifiers are readable slugs, such as classic-card-games; English/French display names remain in genres.

The booking forecast uses the same Build 2 outing composite as the API demonstration. Existing reservation and checkout behavior remain supported. Other planned resources are not claimed finished.

## Reproduction and checks

For the current configured installation, keep the USB attached, start Apache and MariaDB through Wampoon, and open the normal website. Private config.local.php contains the connection and is excluded from Git; config.example.php is the shareable template. Do not import a fresh schema over existing data. For a fresh installation, consult README.md and SCHEMA.md for dependencies, schema and explicit migration commands. Symfony YAML 7.4.22 was added for representation parsing and encoding; run composer install from the locked dependencies.

Runtime: Wampoon PHP 8.5, MariaDB/MySQL, PDO MySQL for live data, PDO SQLite for disposable tests, cURL for weather, SimpleXML for XML checks. Do not share private data, credentials, sessions or runtime backups.

Latest local automated checks:

| Suite | Passed |
|---|---:|
| tests/run.php | 453 |
| tests/build2.php (also run by admin-games-api.php) | 48 |
| tests/admin-games-api.php additional checks | 23 |
| tests/game-columns.php | 17 |
| tests/genre-codes.php | 9 |
| tests/build2-http.php | 21 |
| tests/representations.php additional checks | 43 |
| Total, counting Build 2 checks once | 614 |

These suites mainly use isolated SQLite. The catalogue import is separately checked in a disposable MySQL database. Live migration verification compares all unrelated table hashes and every game field apart from the intended category identifier. This is focused verification, not a claim of production readiness.

Evidence: docs/responses/build2-current.json and build2-http.json. Earlier Build 1 evidence is retained separately. The previous update verified the browser game workflow on synthetic data. Follow BUILD2-WALKTHROUGH.md to record the current human demonstration and screenshots; do not substitute automated evidence for unperformed manual checks.

## Access and failure behavior

Public reads are allowed. Administrator writes require an authenticated administrator session and X-CSRF-Token. Browser and Postman cookies are separate. Customer ownership checks continue for existing account, reservation, cart and order features. Failed providers retain local location data and return weather:null, degraded:true and a warning. Dates beyond the provider forecast range are explicitly separate from an outage.

## Remaining plan and release packet

Complete broader role/ownership/integrity QA, arbitrary-location coordinates, concurrency controls and remaining planned domain APIs in the agreed Build 3 allocation. Check any additional LEA requirements before submission.

Project authors: Kiara Bartuccio and Audréane Deschênes. Assistant implementation assistance was used. Record actual owners/reviewers after review. Earlier recorded manual Postman results remain supporting historical evidence, not a claim that every current page was manually retested by those people.

The release packet needs the reviewed exact commit SHA, task status, reproducible setup, schema/diagrams, contract/requests, expected-versus-actual tests, known limitations and submission record. Confirm teacher repository access and LEA receipt. No external project-board update or human review is claimed here. Do not silently move a submitted tag.

## Local MVC organization

Controllers call table models instead of issuing SQL. GameModel, GenreModel and LocationModel contain the catalogue database operations, while CatalogApiController handles requests and responses. Twig templates remain the views. This source reorganization does not require a database migration. Commit/push and the reviewed submission SHA are left to the project authors.

## Current review tasks

Representation and validation fixes were checked on November 3 2026. See BUILD2-VERIFICATION.md for commands and evidence and SECURITY-PLAN.md for access rules. A read-only PHP consumer is available in bin/php-consumer.php. The email setup instructions and editable templates have been preserved. The original Build 1 pages and Lab 7 client remain available.

Local tracking: B2-01 through B2-05 have implementation and automated evidence; B2-06 has deterministic integration and controlled-failure evidence, with live provider demonstration still to record; B2-07 has implementation/documentation, with release review and submission still pending. These statuses do not claim the external project board was updated.

Representation verification on November 5, 2026 covers the full game CRUD workflow in JSON, XML and YAML, including nested details, location arrays and accented text. Submission still requires the authors’ final review, chosen commit SHA and LEA receipt.
