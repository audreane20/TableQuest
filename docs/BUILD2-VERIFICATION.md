# Build 2 verification record

Checked November 3 2026 on the local build2-deliverable working tree. Committed base: 308098c. The working tree also contains earlier uncommitted work and the fixes from this review; the base SHA is not a submitted snapshot of those changes. The cached lab7-client-updated commit 3bfed14 is already an ancestor. No commit, merge, push or submission was performed.

## Results

| Suite | Passed checks | Scope |
|---|---:|---|
| tests/run.php | 453 | Website and model regressions including ownership sessions bookings checkout and weather |
| tests/build2.php | 48 | API CRUD collections representations access checks and fake upstream |
| tests/admin-games-api.php additional | 23 | Rich editor images and stock preservation |
| tests/game-columns.php | 17 | Disposable game-column migration |
| tests/genre-codes.php | 9 | Readable category codes |
| tests/build2-http.php | 21 | Real HTTP routes login CSRF JSON XML YAML and controlled upstream failure |
| tests/representations.php additional | 22 | Format equivalence parsing bounds hostile inputs and field-level validation |
| Total without repeated Build 2 checks | 593 | Isolated fixtures |

The admin and representation suites each include the 48 Build 2 checks. Count those 48 only once. Reports are in docs/responses/build2-current.json, build2-http.json and representations-current.json. The suites use in-memory SQLite or var/build1 fixtures. They do not validate live MySQL concurrency or current remote provider connectivity. Image tests use a synthetic upload and remove it afterwards.

## Reproduce

Use PHP 8.2 or later within PHP 8.x, Composer 2 and the locked dependencies. This run used PHP 8.5.1. Enable PDO SQLite for disposable tests, SimpleXML for XML, and cURL for weather and HTTP checks. For the deployed website enable PDO MySQL. Run composer install first.

Wampoon's default CLI session path was missing. The regression run passed after specifying an existing disposable session folder. From the project root in PowerShell:

```powershell
$php = 'E:\eCommerce\Wampoon\apps\php\php.exe'
$settings = @('-d','extension_dir=E:/eCommerce/Wampoon/apps/php/ext','-d','browscap=')
New-Item -ItemType Directory -Force var/test-sessions | Out-Null
$sessions = 'session.save_path=' + (Join-Path (Get-Location) 'var/test-sessions')
& $php @settings -d $sessions tests/run.php
& $php @settings tests/admin-games-api.php
& $php @settings tests/game-columns.php
& $php @settings tests/genre-codes.php
& $php @settings tests/representations.php
& $php @settings tests/build2-http.php 18092
```

Port 18092 must be free. The HTTP suite starts and stops its own server and forces a controlled weather failure. Do not confuse this with an actual provider outage. Saved evidence is overwritten when these suites run. The PHP consumer can be shown against the normal local server without creating or changing a booking:

```powershell
& $php @settings bin/php-consumer.php http://localhost/TableQuest/public 1
```

## Still to record

Record a signed-in live browser demonstration and database readback, current Open-Meteo connectivity, expected and actual screenshots, the final reviewed commit SHA, actual contributors/reviewers, teacher repository access, external board updates and the LEA submission receipt. None of those human or external actions is claimed by automated tests.
