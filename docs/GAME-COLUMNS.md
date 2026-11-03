# Games as database columns

Games now use separate fields in `games`: `id`, `name`, `price` (CAD cents),
`stock`, `genre`, `players`, `age`, `duration`, `publisher`, `languages`, `image`, bilingual `description_en` / `description_fr` and
`contents_en` / `contents_fr`, plus the existing `deleted` flag.
`game_locations` stores one row for each game/location membership. Its composite
primary key prevents duplicate memberships; its game foreign key preserves
referential integrity. Location IDs retain the application's existing meaning.

The games table no longer contains a JSON `data` column. Versioned API requests
and responses still use JSON (or negotiated XML responses); that is a wire
format, not how game attributes are stored. Locations and order receipt details
retain their existing storage in this change.

## Existing database upgrade

Do not reimport an empty schema or replace the database.

1. Back up the whole database through phpMyAdmin → Export → Quick → SQL.
2. Pause website writes during the coordinated code/schema upgrade.
3. Run the developer migration utility `bin/migrate-game-columns.php` with the
   configured PHP environment. It uses the existing private database connection.
4. The utility first saves a private SQL backup of the legacy games table in
   `var/database-backups/`, decodes and validates every legacy record, adds game
   columns and membership rows, and verifies all copied values before removing
   the old `data` column. It preserves original game IDs and deletion flags.
   Invalid/unknown legacy fields stop the migration rather than being discarded.
5. Deploy the matching application version and reopen the website.
6. In phpMyAdmin → games → Structure/Browse, verify the separate columns.

MySQL schema changes are not a single rollbackable transaction. If interrupted,
keep writes paused and rerun the migration; the legacy column is retained until
verification completes. Keep the SQL backup for recovery. Do not restore an old
snapshot over newer sales or orders.

The fresh schema is `db/tablequest-phpmyadmin.sql`. The schema diagram is in
SCHEMA.md. The importable `db/catalog.sql` snapshot now uses separate columns
and synchronizes matching games' membership rows; upgrade the schema before
importing it. New records use local IDs and existing matching names keep theirs.

## Normal website workflow

Open `/admin?tab=games` while signed in as an administrator. Search/filter, sort
and choose the page size. Edit stock in the table; use Create or Edit for full
game details, custom genres and photos. Remove game requires confirmation and
keeps historical order receipts. Filter/sort settings remain in navigation URLs.
New games are shown newest-first after creation.

The page calls the actual `/api/v1/games` collection and item operations:
GET, POST, PUT, PATCH and DELETE. The protected `/games/{id}/editor` read supplies
full editable fields; `/games/{id}/image` accepts a validated multipart photo.
Writes require the existing administrator cookie session and CSRF token. Failed
requests leave the form visible, and a failed photo upload can be retried on the
already-saved record without creating a duplicate game. Error messages use text
nodes and the existing API policy logs request IDs without form bodies/secrets.

## Verification

- `tests/game-columns.php`: legacy conversion, invalid-record rejection,
  repeat migration, IDs, memberships, deletion flags and receipt references.
- `tests/admin-games-api.php`: complete website-editor payloads, custom genres,
  stock, photos, ownership/CSRF denial, validation and deletion.
- Existing checkout, regression, Build 2 and HTTP suites remain applicable.
- `tests/catalog-import.php`: isolated MySQL snapshot/import compatibility.

## Readable category identifiers

Custom categories now use readable identifiers such as `classic-card-games` instead of generated hashes. The explicit `bin/migrate-game-columns.php` utility also migrates old hashed category codes transactionally, preserving English/French labels and updating game references. It saves a private recovery snapshot before category changes. Existing category names are reused; slug collisions get numeric suffixes. This does not modify receipt/order data.

## Decoration is generated

Game colour and symbol are generated from the game ID for display only. They are not database columns or shared catalogue fields. Run `bin/remove-game-decoration.php` after updating an existing installation; it saves a private game backup, removes only those two columns and verifies the remaining values. New schemas already omit them.
