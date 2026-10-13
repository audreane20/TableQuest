# Build 1 release manifest

Based on the course guide supplied on 2026-10-12. Build 1 is due **2026-10-14**; Build 2 **2026-10-29**; Build 3 **2026-11-19**. Implementation is cumulative.

## Snapshot and submission

- Repository: https://github.com/audreane20/TableQuest
- Main tracking issue: #41; Postman evidence: #38.
- Local implementation commit observed: `685bd21a2e253c782ce40210c6efd0786c8753de` (Adding build one requirements).
- Course-guide documentation refinements were made after that commit. Include them in the reviewed release snapshot.
- Exact submitted SHA: **pending**; the user confirmed the build has not been submitted.
- Teacher repository access: **not yet confirmed**.
- LEA submission instructions and submission receipt: **pending**. A push alone is not submission.
- A `build-1` tag is optional according to the guide. Never silently move a submitted tag.

## Requirement mapping

| Requirement | Tracking | Status and evidence |
|---|---|---|
| Runnable PHP scaffold | #41 | Implemented; dependency/config files and README setup; final snapshot reproduction pending |
| Database schema, keys and synthetic seed | #2, #41 | Schema and SCHEMA.md; isolated SQLite fixtures verified |
| Database-backed item and list GET | #41, PR #39 | Both flows verified; GameApiController queries PDO |
| Basic page for both reads | #28, #41 | /build1 browser checks passed |
| OpenAPI and endpoint status | #41 | docs/openapi.yaml and ENDPOINTS.md; explicit item and list examples |
| Four saved request checks | #38 | 4 requests, 12 Newman assertions; actual responses saved |
| Build SHA, owners/reviewers, handoff | #41 | Partial; submitted SHA and actual ownership/review evidence pending |

Tracking references can cover broader work than these individual acceptance criteria; a closed issue alone is not test evidence.

## Contributors and review

Team: Kiara Bartuccio (`kiarabartuccio`) and Audréane Deschênes (`audreane20`). PR #39 was authored and merged by Kiara; no submitted GitHub reviews were returned when checked. Individual task ownership and actual reviewers must be confirmed by the team. Do not infer reviewer approval from a merge or assign credit from these notes.

## Changes in this first release

Database-backed retrieval endpoints, bilingual API demo page, isolated seeded/empty fixtures, explicit seed command, saved Postman assertions, OpenAPI, ER diagram and reproducible evidence. There is no previous submitted build to compare against.

## Named deferred tasks

These task IDs are manifest identifiers, not new GitHub issue numbers. Track them on the project board and assign owners/reviewers.

| ID | Build | Task |
|---|---|---|
| B2-CRUD | 2 | Create/update/delete API operations and multi-step client workflows |
| B2-COLLECTIONS | 2 | Filtering, sorting, pagination, query validation and preserved navigation links |
| B2-FORMATS | 2 | JSON/XML/YAML content negotiation and documented representations |
| B2-MIDDLEWARE | 2 | Shared middleware, richer validation, structured errors and logging |
| B2-COMPOSITION | 2 | External-service composition with explicit failure behavior |
| B3-SECURITY | 3 | Complete authentication/authorization and failure/integrity checks |
| B3-QA | 3 | Harden composition/representations and complete agreed scope and QA |

## Reproduce and known limitations

See [the demonstration guide](BUILD1-GUIDE.md) for PHP 8.5.1/SQLite setup, seed, two servers, pages and tests; [README](../README.md) for dependencies and secret-free configuration. Schema: db/tablequest-phpmyadmin.sql, adapted for SQLite by the application.

The supplied guide requires a relational database but does not specify MySQL in this excerpt. SQLite is relational. Check any separate prescribed-stack instructions before deciding whether a MySQL demonstration is necessary. MySQL was not exercised by the recorded tests.

Recorded evidence predates these documentation refinements. Reproduce the final snapshot before submission. Board status, teacher access, reviewer attribution and LEA receipt must be verified separately. Future planned operations are not implemented API claims.
