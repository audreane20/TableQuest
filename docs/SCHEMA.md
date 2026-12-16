# Database schema

For a new MySQL database, import `db/tablequest-phpmyadmin.sql`. We use the same table definitions for SQLite through `Database::sqliteSchema()`. The Build 1 demo runs on separate SQLite databases.

```mermaid
erDiagram
    games ||--o{ game_locations : available_at
    locations ||--o{ location_hours : follows
    locations {
        integer id PK
        text name
        text area
        text address
        text color
        integer patio
        integer accessible
        decimal latitude
        decimal longitude
        integer deleted
    }
    location_hours {
        integer location_id PK,FK
        varchar day_key PK
        varchar opens
        varchar closes
    }
    users ||--o{ cart_items : owns
    users ||--o{ favorites : saves
    users ||--o{ orders : places
    orders ||--|{ order_items : contains
    orders ||--o{ order_notifications : queues
    users ||--o| account_security : has
    users ||--o{ account_tokens : has
    users ||--o| admin_users : grants
    reservations ||--o{ reservation_slots : occupies
    users {
        integer id PK
        varchar email UK
        varchar owner_token UK
        varchar password_hash
    }
    games {
        integer id PK
        varchar name
        integer price "CAD cents"
        integer stock
        varchar genre
        integer age
        varchar players
        varchar duration
        varchar publisher
        varchar languages
        varchar image
        text description_en
        text description_fr
        text contents_en
        text contents_fr
        integer deleted "0 active, 1 deleted"
    }
    game_locations {
        integer game_id PK,FK
        integer location_id PK
    }
    cart_items {
        integer user_id PK,FK
        integer game_id PK
        integer quantity
    }
    checkout_holds {
        integer user_id PK
        integer game_id PK
        integer quantity
        integer expires_at
    }
    favorites {
        integer user_id PK,FK
        integer game_id PK
    }
    account_security {
        integer user_id PK,FK
        integer session_version
    }
    account_tokens {
        varchar token_hash PK
        integer user_id FK
        varchar purpose "unique with user_id"
    }
    admin_users {
        integer user_id PK,FK
    }
    reservations {
        integer id PK
        varchar confirmation UK
        varchar owner_token
        integer location_id
    }
    reservation_slots {
        integer location_id PK
        integer table_number PK
        varchar seating PK
        varchar booking_date PK
        varchar booking_time PK
        integer reservation_id FK
    }
    auth_attempts {
        integer id PK
        varchar identity_key
        varchar ip_key
        integer attempted_at
    }
    orders {
        integer id PK
        integer user_id FK
        varchar confirmation UK
        varchar checkout_token UK
        text contact_name
        text contact_email
        text contact_phone
        text contact_address
        text contact_billing_address
        text contact_method
        text contact_language
        integer subtotal
        integer discount
        integer shipping
        integer gst
        integer qst
        integer total
        varchar status
        varchar tracking
    }
    order_items {
        integer order_id PK,FK
        integer game_id PK
        varchar name "snapshot"
        integer unit_price "cents snapshot"
        integer quantity
    }
    order_notifications {
        integer id PK
        integer order_id FK
        integer recipient_id
        varchar kind
        varchar email
        varchar status
        integer attempts
    }
```

Only SQL foreign keys are drawn. Each checkout hold uses the customer and game IDs as its key and stores the quantity and expiry time. Cart/favorite `game_id` references and reservation `owner_token` ownership are currently enforced by application code, not SQL foreign keys. Locations are stored in the locations table; the setup script can insert sample locations into an empty table. `auth_attempts` has indexes on identity/time and IP/time. The reservation-slot composite primary key prevents allocating the same table/time twice. User-dependent tables cascade on user deletion; reservation slots do not cascade.

## Games and synthetic rows

Checkout adds order receipts and notification records. Order items retain product identifiers and snapshots without a product FK so receipts survive catalogue changes. Notification recipient IDs are historical identifiers without user FKs; current admin permission is checked again before sending. Orders retain a user FK without cascading deletion.

Games have individual columns for name, price, stock, genre, age, players, duration, publisher, languages, image and bilingual descriptions/contents, plus a soft-delete flag. The `game_locations` table stores one row per game/location membership and has a foreign key to games. The old game `data` column is removed by an explicit, verified migration. The public API maps the `price` column to `priceCents` and returns only id, name, priceCents, genre, stock. Inventory and prices below are fictional demonstration values.

| ID | Name | Price cents | Stock |
|---|---|---:|---:|
| 1 | Catan | 5999 | 12 |
| 2 | Azul | 4499 | 8 |
| 3 | Wingspan | 7499 | 5 |
| 4 | Codenames | 2999 | 20 |
| 5 | Dixit | 4999 | 0 |
| 6 | Ticket to Ride | 6999 | 9 |

In phpMyAdmin, inspect `SELECT id, name, price, stock, genre, deleted FROM games ORDER BY id;`. In the isolated demo, `tests/build1.php` reads these rows directly through PDO and compares them with both API responses. A seed is inserted explicitly through `Catalog::seed()`; HTTP requests never reseed an empty database.

## Updating an existing database

Use these steps for installations that still store game data in a JSON column. For a fresh database, follow the [setup instructions](../README.md).

1. Back up the database in phpMyAdmin: Export → Quick → SQL.
2. Pause catalogue edits and checkouts during the code/schema update.
3. Run the developer utility `bin/migrate-game-columns.php` with the configured PHP environment. It saves a private backup, validates the legacy JSON records, copies the fields and game-location links, and verifies them before removing the old data column. IDs and historical orders are preserved.
4. If the old color/symbol columns remain, run `bin/remove-game-decoration.php`. It backs up the game rows and removes only those decoration columns. Decoration is generated by the website.
5. Use the matching source files in Wampoon and verify games in phpMyAdmin before reopening writes.

MySQL schema changes are not one rollbackable transaction. Keep writes paused if an upgrade is interrupted, retain the backup, and rerun the migration after resolving the error. Do not restore an old snapshot over newer orders.

### Opening hours

The application creates `location_hours` on connection. Existing cafés keep the original noon to 10 p.m. schedule, with an 11 p.m. closing on Fridays and Saturdays, until an administrator saves their hours.

Each location has one row per weekday after editing. Keys 1 through 7 mean Monday through Sunday. A YYYY-MM-DD key overrides the corresponding weekday for one date in Montréal time. Both time fields are empty on closed days. Past exceptions are ignored. The location's `deleted` column uses 0 for active, 1 for permanently closed and 2 for temporarily closed. Closing a location keeps its game links and reservation history. **Delete location** removes the café, its hours, game links and table slots. Past reservations stay in the account history. Staff must move or cancel any ongoing or upcoming confirmed bookings first.

### Location and order payload migration

Locations store the name, area, address, colour, patio availability, accessibility, latitude and longitude in individual columns. Orders store checkout contact, shipping, billing, and receipt fields as scalar snapshots on the order. Line items and notification history remain in their related tables. The application reconstructs the existing location and receipt structures when reading those columns.

For an existing database, pause application writes and restore a private full backup to a separate database to verify recovery. Run `php bin/migrate-payload-columns.php --verified-backup <backup-file>` using the application’s configured PHP environment. The migration validates both payload shapes, checks the converted values and row IDs, and then removes `locations.data` and `orders.details`. If interrupted, keep writes paused and rerun after resolving the failure. Verify the application against the migrated database before reopening writes.

The category migration replaces old generated genre codes with readable codes such as classic-card-games while preserving both language labels and game references. New schemas already use the current fields.

Run `tests/game-columns.php` and `tests/genre-codes.php` to check the migration. The [Build 2 walkthrough](BUILD2-WALKTHROUGH.md) covers the website and API.
