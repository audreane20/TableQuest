# Build 1 demonstration guide

Build 1 was due October 14, 2026. The [release manifest](BUILD1-MANIFEST.md) covers the requirements, team responsibilities, later builds, teacher access and LEA submission.

## What we checked on October 12, 2026

We ran the project with PHP 8.5.1 and SQLite. All 234 regression checks and 38 HTTP checks passed. The [saved responses](responses/build1-current.json) include the time, expected and actual status codes, response bodies and a matching database row.

Newman passed all 4 Postman requests and 12 assertions. We also checked PHP and JavaScript syntax, ran `git diff --check` and validated the API with `swagger-cli validate docs/openapi.yaml`.

| Case | Expected | Actual |
|---|---|---|
| Existing ID 1 | 200 JSON object | 200; Catan, id 1, priceCents 5999 |
| Unknown ID 999999 | 404 JSON error | 404; Game not found |
| Populated collection | 200 JSON array | 200; six games |
| Empty collection | 200 JSON array | 200; [] |

In the browser we saw six games, selected Catan, tried an unknown ID and checked the empty list. We temporarily renamed a game in the SQLite demo and saw the change in both the list and the individual result. The test restored the row in `finally` and checked it again. This run used only the demo databases.

The [empty MySQL schema](../db/tablequest-build1-empty.sql) reproduces the original Build 1 empty-list case. The two-server demo below uses SQLite.

## Run the two demo servers

Run these commands from `Wampoon/htdocs/TableQuest`. They reset `var/build1/populated.sqlite` and `var/build1/empty.sqlite`. Use these databases for sample data only.

```powershell
$wampoon = (Resolve-Path ../..).Path
$php = "$wampoon/apps/php/php.exe"
$phpArgs = @('-n','-d',"extension_dir=$wampoon/apps/php/ext",'-d','extension=pdo_sqlite','-d','extension=mbstring')
& $php @phpArgs bin/build1-fixtures.php
$env:TABLEQUEST_BUILD1_FIXTURE = 'populated'
& $php @phpArgs -S 127.0.0.1:8086 -t public public/router.php
```

In a second PowerShell terminal in the same folder:

```powershell
$env:TABLEQUEST_BUILD1_FIXTURE = 'empty'
$wampoon = (Resolve-Path ../..).Path
& "$wampoon/apps/php/php.exe" -n -d "extension_dir=$wampoon/apps/php/ext" -d extension=pdo_sqlite -d extension=mbstring -S 127.0.0.1:8087 -t public public/router.php
```

Keep both terminals open. Ctrl+C stops each server. Remove `TABLEQUEST_BUILD1_FIXTURE` from a terminal before using that terminal to launch your normal server. Apache ignores this fixture switch.

1. Open the browser's Network tab and enable **Preserve log**. Visit the [shop](http://127.0.0.1:8086/shop) and inspect the response to `GET /api/v1/games`.
2. Select Catan. Compare its price and stock on the page with the response to `GET /api/v1/games/1`. Prices in the API are in cents.
3. Open the [missing game](http://127.0.0.1:8086/games/999999) and check that the page returns 404. Check the [missing API item](http://127.0.0.1:8086/api/v1/games/999999) for the JSON error.
4. Visit the [shop with an empty catalogue](http://127.0.0.1:8087/shop). The page shows an empty state and the collection request returns `200` with `[]`.
5. Return to the first shop and confirm that its games are still there.

## Postman

Import `docs/TableQuest-Build1.postman_collection.json`. Its defaults target ports 8086 and 8087. Run all four requests in Collection Runner. Each asserts status, JSON content type, and expected response data. These seed-specific assertions should use the isolated servers, not a personal catalogue. The same collection passed through Newman; you can repeat it in Postman's desktop interface for your presentation.

```powershell
$wampoon = (Resolve-Path ../..).Path
& "$wampoon/apps/php/php.exe" -n -d "extension_dir=$wampoon/apps/php/ext" -d extension=pdo_sqlite tests/build1.php
```

## Swagger Editor

Open [Swagger Editor](https://editor.swagger.io/), import `docs/openapi.yaml`, and inspect the two GET operations. This file uses JSON syntax, which is valid YAML. Use Postman for live requests; browser cross-origin restrictions can prevent Swagger's hosted “Try it out” from reaching localhost.

## Explain the data flow

PHP renders the shop and game details. When either page opens, [app.js](../public/assets/app.js) refreshes the prices and stock. Slim routes the list request to `CatalogApiController::index()` and the item request to `CatalogApiController::show()`. Both use `GameModel` to read active games. [Schema and keys](SCHEMA.md)

## Project records

- [Repository](https://github.com/audreane20/TableQuest) and [project board](https://github.com/users/audreane20/projects/5/views/1)
- [Game API pull request](https://github.com/audreane20/TableQuest/pull/39), merged October 10 by Kiara Bartuccio in `c75fc0972b48377b8278333cbc3e15a5f16fe2c1`
- [Original manual checks](BUILD1-CHECKS.md) and [Newman and OpenAPI validation](responses/tool-validation.txt)
- [Build 1 requirements and deferred tasks](BUILD1-MANIFEST.md)
