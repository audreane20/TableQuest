# Build 2 verification record

We tested the November 5, 2026 working copy of `build2-deliverable`, based on `959bdd9`.

## Results

| Suite | Passed checks | Scope |
|---|---:|---|
| tests/run.php | 453 | Website and model regressions including ownership sessions bookings checkout and weather |
| tests/build2.php | 48 | API CRUD collections representations access checks and fake upstream |
| tests/admin-games-api.php additional | 23 | Rich editor images and stock preservation |
| tests/game-columns.php | 17 | Disposable game-column migration |
| tests/genre-codes.php | 9 | Readable category codes |
| tests/build2-http.php | 21 | Real HTTP routes login CSRF JSON XML YAML and controlled upstream failure |
| tests/representations.php additional | 43 | Full CRUD in JSON/XML/YAML, nested values, parsing bounds and field validation |
| Total without repeated Build 2 checks | 614 | Isolated fixtures |

In the November run, the admin and representation suites each repeated the 48 Build 2 checks. The total counts them once. The current suites run separately. Reports are in docs/responses/build2-current.json, build2-http.json and representations-current.json. The suites use in-memory SQLite or var/build1 fixtures. They do not validate live MySQL concurrency or current remote provider connectivity. Image tests use a synthetic upload and remove it afterwards.

## Reproduce

Use PHP 8.2 or later within PHP 8.x, Composer 2 and the locked dependencies. This run used PHP 8.5.1. Enable PDO SQLite for disposable tests, SimpleXML for XML, and cURL for weather and HTTP checks. For the deployed website enable PDO MySQL. Run composer install first.

Wampoon's default CLI session path was missing. The regression run passed after specifying an existing disposable session folder. Run these commands in PowerShell from `Wampoon/htdocs/TableQuest`.

```powershell
$wampoon = (Resolve-Path ../..).Path
$php = "$wampoon/apps/php/php.exe"
$settings = @('-d',"extension_dir=$wampoon/apps/php/ext",'-d','browscap=')
New-Item -ItemType Directory -Force var/test-sessions | Out-Null
$sessions = 'session.save_path=' + (Join-Path (Get-Location) 'var/test-sessions')
& $php @settings -d $sessions tests/run.php
& $php @settings tests/build2.php
& $php @settings tests/admin-games-api.php
& $php @settings tests/game-columns.php
& $php @settings tests/genre-codes.php
& $php @settings tests/representations.php
& $php @settings tests/build2-http.php 18092
```

Port 18092 must be free. The HTTP suite starts its own server, simulates a weather outage and stops the server when it finishes. New reports go to `var/test-results/`. To read a forecast from the regular local server, run the PHP consumer.

```powershell
& $php @settings bin/php-consumer.php http://localhost/TableQuest/public 1
```

For later integration results, see the [D4 QA evidence](D4-EVIDENCE.md).
