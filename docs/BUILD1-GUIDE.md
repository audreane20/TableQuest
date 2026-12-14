# Build 1 demonstration guide

Course deadline: **October 14, 2026**. See [release manifest](BUILD1-MANIFEST.md) for requirement mapping, ownership gaps, named later-build tasks, teacher access and LEA submission steps.

## Verification — 2026-10-12

The local changes were tested on PHP 8.5.1 with SQLite. Existing regression suite: **234 checks passed**. Build 1 HTTP suite: **38 checks passed**. [Saved actual HTTP responses](responses/build1-current.json) include timestamps, expected/actual statuses, response bodies, and a matching database row.

The saved Postman collection also passed **all 4 requests and 12 assertions** using Postman's Newman runner (zero failures). `swagger-cli validate docs/openapi.yaml` reported the OpenAPI description valid. PHP and JavaScript syntax checks and `git diff --check` passed.

| Case | Expected | Actual |
|---|---|---|
| Existing ID 1 | 200 JSON object | 200; Catan, id 1, priceCents 5999 |
| Unknown ID 999999 | 404 JSON error | 404; Game not found |
| Populated collection | 200 JSON array | 200; six games |
| Empty collection | 200 JSON array | 200; [] |

Browser verification: six game buttons displayed; Catan selected and displayed with 200; unknown ID displayed 404 and a useful message; isolated empty page displayed 200 and “No games available.” Both endpoints reflected a temporary fixture-only name change, proving database-backed reads. The original fixture was restored in a `finally` block, checked against the original rows, and fetched again. The configured application database was not changed. MySQL execution is not part of this verification.

The [empty MySQL schema](../db/tablequest-build1-empty.sql) reproduces the original Build 1 empty-list case. The two-server demo below uses SQLite.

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

Open [Swagger Editor](https://editor.swagger.io/), import `docs/openapi.yaml`, and inspect the two GET operations. This file uses JSON syntax, which is valid YAML. The root `openapi.yaml` is an identical convenience copy. Use Postman for live requests; browser cross-origin restrictions can prevent Swagger's hosted “Try it out” from reaching localhost.

## Explain the data flow

The demo script calls the collection or item URL. Slim routes the collection to `CatalogApiController::index()` and the item to `GameApiController::show()`. Both use `GameModel` to read active games. The page displays the JSON using `textContent`. [Schema and keys](SCHEMA.md)

## Project records

- [Repository](https://github.com/audreane20/TableQuest) and [project board](https://github.com/users/audreane20/projects/5/views/1)
- [Game API pull request](https://github.com/audreane20/TableQuest/pull/39), merged October 10 by Kiara Bartuccio in `c75fc0972b48377b8278333cbc3e15a5f16fe2c1`
- [Original manual checks](BUILD1-CHECKS.md) and [Newman and OpenAPI validation](responses/tool-validation.txt)
- [Build 1 requirements and deferred tasks](BUILD1-MANIFEST.md)
