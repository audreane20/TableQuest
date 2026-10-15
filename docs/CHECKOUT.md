# Demo checkout

## Current checkout update

Shipping and billing can now be typed manually without any Google key. Required fields, Canadian billing province codes and postal-code formats are checked; shipping remains Québec-only. Manual entry is not proof of deliverability. When configured, Google search is an optional shortcut. Editing a selected address clears its Places association and uses manual validation. Empty or unavailable carts return to the cart before collecting checkout details.

Customer-facing checkout and order labels no longer use demo wording. Payment remains simulated with test card data and no charges; the form states this. The current promotional code is TABLE10. New automatic internal tracking references use the order confirmation, not a carrier tracking number. The sections below describe the original implementation; where they require Google selection or mention DEMO10, this update supersedes them. Verification: 327 automated checks passed, including a complete manually addressed order with separate billing.

## What is implemented

- Login required: Cart → Checkout → address/card validation → review → confirm → saved receipt.
- Fake card format: exactly 16 digits (spaces allowed), MM/YY not expired, 3–4 digit CVV, explicit demo acknowledgement. No Luhn or bank authorization is performed. Card values are discarded after validation: never put in orders, sessions, logs, or emails. Correcting a form requires re-entering the card.
- Google Places API (New) address search with server-side Place Details verification. Both addresses must be selected; billing can match shipping. Canadian billing addresses, Québec-only delivery/pickup. Postal/street components must be present. This recognizes an address, not guaranteed deliverability or unit occupancy.
- Free demo pickup or $9.95 demo shipping. DEMO10 reduces merchandise by 10%. Prices and stock always come from the server.
- GST 5% and QST 9.975% calculated independently on discounted merchandise plus shipping, rounding each tax to cents. QST excludes GST. All amounts are stored in integer cents. Example: two Catan games, DEMO10 and shipping = $119.98 − $12.00 + $9.95 + $5.90 GST + $11.76 QST = $135.59. No charges occur.
- Atomic order/items/notification creation, stock deduction and cart clearing; duplicate confirmation is idempotent. Price/cart changes require another review. Stock failures preserve the cart.
- Customers: Account → Orders, saved receipts and admin-updated demo tracking.
- Admins: Admin → Orders (latest 200), contact/billing/shipping details, stock snapshots, status/tracking updates and email status/retry.
- Delivery statuses: Processing, Shipped, Delivered. Pickup: Processing, Ready, Completed. Demo tracking references can be entered by the admin; a DEMO reference is generated when marking a delivery shipped without one. No carrier API is connected.
- Confirmation email for the customer and separate fulfilment email for every user with admin status when the order is placed. Removed admins are skipped at send time. Card details are never included. Order remains saved if delivery fails.

## Private configuration

The effective configuration inspected during implementation used SQLite, disabled mail, and no Places key. No live Google call or real email delivery was performed.

In your existing ignored `config.local.php`, add this **top-level entry inside the returned array**, preserving all other settings:

```php
'google_places_key' => 'YOUR_PRIVATE_SERVER_KEY',
```

Or set the `TABLEQUEST_GOOGLE_PLACES_KEY` environment variable. Enable **Places API (New)** on the Google Cloud project and configure billing. Restrict the key to that API and to the server IP where appropriate. This key is used only by PHP, never emitted to browser JavaScript. PHP needs the cURL extension and working HTTPS certificate validation. There is no fallback that disables TLS verification.

The address search remains unavailable and confirmation is blocked until Places is configured and successful. A Google outage is surfaced as an error; it is not treated as an accepted address. API queries are limited to 30 per minute per signed-in session.

Configure the existing `mail` array for Gmail SMTP using [EMAIL_SETUP.md](EMAIL_SETUP.md), and set `app_url` to your actual site base (for example `http://localhost/TableQuest/public`). The `file` transport saves local previews, not sent messages; `disabled` leaves deliveries marked failed for admin retry. No separate owner email setting is necessary: recipient users come from `admin_users` joined with `users`.

Do not commit credentials. Use only synthetic contact and card details when demonstrating. Admin email retry skips already-sent messages. A `sending` notification left by a process interruption requires manual inspection before retry to avoid accidental duplicate delivery; exactly-once external email delivery cannot be guaranteed across a process crash.

## Database

The existing single SQL file `db/tablequest-phpmyadmin.sql` includes `orders`, `order_items`, and `order_notifications`. No second SQL file is needed. Existing rows are preserved by CREATE TABLE IF NOT EXISTS. `Database::connect()` creates the additive checkout tables for the configured MySQL database, and SQLite continues using the canonical schema adapter.

If you inspect a separate `tablequest` database in phpMyAdmin while the app uses SQLite, you will not see SQLite orders there. To use MySQL, import the single SQL file and set the existing private DSN to that database; do not switch a populated site without migrating its account/catalogue data first.

Orders reference their account; order items keep immutable name/price/quantity snapshots and intentionally do not require the product to remain active. No payment-card columns exist. Notifications are queued inside the same order transaction.

## Verification

Implementation verification: 295 automated checks passed, including compilation of the real route patterns and Google response parsing. Modified PHP files and checkout JavaScript passed syntax checks. Live browser preview was blocked by the automatic approval review service's usage limit; visual verification remains pending.

Run `tests/run.php` with PHP, PDO SQLite and mbstring. Checkout tests use in-memory synthetic databases, mocked Google responses, and a fake mail transport. They cover prices/taxes, promo/shipping, duplicate submissions, ownership, role checks, CSRF, card rejection and non-storage, address selection, stale stock, late-write rollback, customer/admin emails, email failures/retries, bilingual templates, and tracking.

Live setup checks still required after configuring keys: select a real public Québec address, confirm a synthetic order using a mailbox you control, verify the customer and admin inboxes, then change tracking as an admin and verify the customer view. Do not send test emails to invented third-party addresses.

## Sources

- [Revenu Québec — calculating GST and QST](https://www.revenuquebec.ca/en/businesses/consumption-taxes/gsthst-and-qst/collecting-gst-and-qst/calculating-the-taxes/)
- [Google Places Autocomplete (New)](https://developers.google.com/maps/documentation/places/web-service/place-autocomplete)
- [Google Place Details (New)](https://developers.google.com/maps/documentation/places/web-service/place-details)
- [Google Places attribution and usage policies](https://developers.google.com/maps/documentation/places/web-service/policies)

## Orders database correction (October 15, 2026)

The USB website previously inherited the SQLite DSN from config.example.php.
Past Orders reads OrderModel::history(), which selects orders by the signed-in
user ID; checkout writes orders, items and notifications through that same PDO
connection. phpMyAdmin showed a separate, older MySQL tablequest database.

The current private config now selects MySQL tablequest on 127.0.0.1:3306.
Select **tablequest** in phpMyAdmin and refresh the database navigation.
The transfer verified every field of all 15 tables, including 5 orders, 5 item
rows and 10 notification rows. Existing accounts, passwords, reservations,
game inventory, tracking, timestamps and receipt details were retained.
The older MySQL data was backed up to var/database-backups/tablequest-before-consolidation.sql; its backup was restored temporarily and verified against every original row. The active database was then moved from tablequest_app to tablequest, and the empty tablequest_app database was removed. A backup of the active data is also in var/database-backups. The original var/tablequest.sqlite was preserved.
Notification records were copied as-is; no emails were sent by the transfer.

For future transfers, stop website writes, import the canonical schema into a
new empty target (change both CREATE DATABASE and USE to the chosen name), and
run bin/migrate-sqlite-to-mysql.php with TABLEQUEST_MYSQL_DSN,
TABLEQUEST_MYSQL_USER and TABLEQUEST_MYSQL_PASSWORD. The script includes all
checkout tables and custom genres, refuses a populated target, and rolls back
row changes if copying or verification fails. It never changes the site config.
Do not rerun it against the active populated database.

The previous private configuration is saved in ignored
var/config.before-mysql.local.php. Restoring it returns to the retained SQLite
snapshot; orders placed after switching to MySQL would need to be transferred
back first. Do not restore it casually or commit either private config.
