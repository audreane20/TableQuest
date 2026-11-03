# Build 1 demonstration guide

Course deadline: **October 14, 2026**. See [release manifest](BUILD1-MANIFEST.md) for requirement mapping, ownership gaps, named later-build tasks, teacher access and LEA submission steps.

## Current verification — 2026-10-12

The local changes were tested on PHP 8.5.1 with SQLite. Existing regression suite: **234 checks passed**. Build 1 HTTP suite: **38 checks passed**. [Saved actual HTTP responses](responses/build1-current.json) include timestamps, expected/actual statuses, response bodies, and a matching database row.

The saved Postman collection also passed **all 4 requests and 12 assertions** using Postman's Newman runner (zero failures). `swagger-cli validate docs/openapi.yaml` reported the OpenAPI description valid. PHP and JavaScript syntax checks and `git diff --check` passed.

| Case | Expected | Actual |
|---|---|---|
| Existing ID 1 | 200 JSON object | 200; Catan, id 1, priceCents 5999 |
| Unknown ID 999999 | 404 JSON error | 404; Game not found |
| Populated collection | 200 JSON array | 200; six games |
| Empty collection | 200 JSON array | 200; [] |

Browser verification: six game buttons displayed; Catan selected and displayed with 200; unknown ID displayed 404 and a useful message; isolated empty page displayed 200 and “No games available.” Both endpoints reflected a temporary fixture-only name change, proving database-backed reads. The original fixture was restored in a `finally` block, checked against the original rows, and fetched again. The configured application database was not changed. MySQL execution is not part of this verification.

## Start reproducible demo servers

From the repository root, initialize **dedicated, disposable** databases. This resets only `var/build1/populated.sqlite` and `var/build1/empty.sqlite`; never use these fixtures for real accounts or purchases.

```powershell
$php = 'E:/eCommerce/Wampoon/apps/php/php.exe'
$phpArgs = @('-n','-d','extension_dir=E:/eCommerce/Wampoon/apps/php/ext','-d','extension=pdo_sqlite','-d','extension=mbstring')
& $php @phpArgs bin/build1-fixtures.php
$env:TABLEQUEST_BUILD1_FIXTURE = 'populated'
& $php @phpArgs -S 127.0.0.1:8086 -t public public/router.php
```

In a second PowerShell terminal in the same folder:

```powershell
$env:TABLEQUEST_BUILD1_FIXTURE = 'empty'
& 'E:/eCommerce/Wampoon/apps/php/php.exe' -n -d extension_dir=E:/eCommerce/Wampoon/apps/php/ext -d extension=pdo_sqlite -d extension=mbstring -S 127.0.0.1:8087 -t public public/router.php
```

Keep both terminals open. Ctrl+C stops each server. Remove `TABLEQUEST_BUILD1_FIXTURE` from a terminal before using that terminal to launch your normal server. Apache ignores this fixture switch.

1. Open [populated demo](http://127.0.0.1:8086/build1). It fetches the list automatically.
2. Select Catan; expand both JSON sections to compare list and object.
3. Enter `999999` and select **Show game** for the 404 case.
4. Open [empty demo](http://127.0.0.1:8087/build1) and expand its collection JSON.
5. Return to the populated demo and select **Load games** to show the intact seed.
6. Use browser Network tools to inspect the two GET requests and headers if requested by the evaluator.

## Postman

Import `docs/TableQuest-Build1.postman_collection.json`. Its defaults target ports 8086 and 8087. Run all four requests in Collection Runner. Each asserts status, JSON content type, and expected response data. These seed-specific assertions should use the isolated servers, not a personal catalogue. The same collection passed through Newman; you can repeat it in Postman's desktop interface for your presentation.

```powershell
& 'E:/eCommerce/Wampoon/apps/php/php.exe' -n -d extension_dir=E:/eCommerce/Wampoon/apps/php/ext -d extension=pdo_sqlite tests/build1.php
```

## Swagger Editor

Open [Swagger Editor](https://editor.swagger.io/), import `docs/openapi.yaml`, and inspect the two GET operations. This file uses JSON syntax, which is valid YAML. The root `openapi.yaml` is an identical convenience copy. `docs/openapi-planned.yaml` preserves the earlier future API design and is **not** the Build 1 contract. Use Postman for live requests; browser cross-origin restrictions can prevent Swagger's hosted “Try it out” from reaching localhost.

## Explain the data flow

`public/build1.js` fetches → `public/index.php` selects the Slim route → `GameApiController::index()` or `show()` calls `GameModel` → PDO reads the `games` columns → a JSON array or object is returned. The item query binds the numeric identifier. Both queries exclude `deleted=1`; the list orders by ID. The basic page displays results with `textContent`. No controller response contains a hardcoded game list. [ER diagram and keys](SCHEMA.md).

## Repository, board and submission evidence

- [Repository](https://github.com/audreane20/TableQuest)
- [TableQuest Developement Board](https://github.com/users/audreane20/projects/5/views/1), supplied by Audréane. Contents/owners remain unverified: the available browser is signed out and GitHub returned 404; the connector does not expose Projects.
- [PR #39 — Build1 games api](https://github.com/audreane20/TableQuest/pull/39), authored and merged by `kiarabartuccio`, merged 2026-10-10. Merge commit: `c75fc0972b48377b8278333cbc3e15a5f16fe2c1`. GitHub returned no submitted reviews. Do not describe the merger as a reviewer.
- Historical test base: `678ab3506052e2954ff446d4137fce6acc103127`. The implementation is now in local commit `685bd21a2e253c782ce40210c6efd0786c8753de` (Adding build one requirements). Later course-guide documentation refinements must also be committed. Neither SHA is claimed as submitted.
- Exact submitted commit: **pending — user confirmed Build 1 is not submitted yet**. Historical test report names `5b0debacabcd2fa6237ec1b0acaf4223796f06f8`; test evidence does not establish submission.

Before submission, identify each Build 1 card's actual owner/reviewer, link the completed PRs, and record the exact submitted commit. Do not mark the entire checklist complete until this evidence is supplied.

## Build 2/3 board work to track

These are prepared backlog entries, not claims that the board has been updated:

- Build 2: game create/update/delete API; validation and authorization; filtering, sorting, pagination; normalize game attributes/relations where appropriate.
- Build 2: reservation/location API contracts and database-backed location data; inventory and admin workflows.
- Build 3: checkout/payment provider, orders, shipping/tracking; email delivery configuration and end-to-end auth validation; remaining business features and accessibility/responsive review.

Existing website authentication and account pages are outside the Build 1 GET API demonstration. Assign owners and reviewers on the board with the team.
