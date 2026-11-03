# Sharing catalogue changes with the team

GitHub shares project files. Each teammate's Wampoon database is separate.
Adding a game, changing stock or uploading an image in the admin page does not
update GitHub by itself.

## What to share

The catalogue export produces `db/catalog.sql` and copies uploaded product
images into `public/assets/games/shared/`. It contains game details, current
stock, soft-delete flags and categories. It excludes accounts, passwords,
orders, reservations, carts, sessions and private configuration.

## Coworker: import an update without a terminal

1. Pull the same branch containing the catalogue snapshot and product images.
2. Start Apache and MySQL in Wampoon. This snapshot requires the game-column migration described in GAME-COLUMNS.md before importing.
3. In phpMyAdmin, select the existing TableQuest database.
4. Use **Export → Quick → SQL → Go** to save a backup first.
5. Pause checkouts and catalogue edits during the import.
6. Select **Import**, choose `db/catalog.sql`, and click **Go/Import**.
7. Refresh the shop and the games table. New games such as UNO should appear.

Existing game IDs are retained by matching trimmed, case-insensitive names.
New games receive a local automatic ID, so another game's ID is never reused.
Matching names receive the snapshot's stock and details; importing twice does
not create duplicate games. Unrelated games and all order records are retained.
If a teammate has an unrelated game with the same name, or has independently
renamed a game, resolve that naming difference before importing. Existing
catalogue images use the tracked paths included with the snapshot.

This is a point-in-time catalogue update, not a shared live inventory service.
Coordinate whose stock snapshot is authoritative before importing: an older
snapshot would replace newer local stock for matching games. Teammates' sales
are not merged. Renamed games should be coordinated explicitly.

## Refreshing the shared snapshot

After further admin edits, re-export from the current database and push the SQL
snapshot and any new images together. Pushing code alone does not refresh it.
The developer utility `bin/export-catalog.php` reads the configured database;
it never exports private records or modifies the source database. Database
access must be running before generating the export. Do not substitute a stale
backup for current stock.

## Local files

Keep `config.local.php`, `var/` databases, logs and local backups off GitHub.
Installed Composer dependencies belong in `vendor/` locally; the repository
keeps `composer.json` and `composer.lock` to reproduce them. Follow README
installation instructions on a fresh checkout. Never upload a full personal
SQL database as a substitute for the catalogue-only snapshot.
