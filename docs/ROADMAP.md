# Current increment

Build 2 implementation, verification and the current Build 3 task board are maintained in [BUILD2-MANIFEST.md](BUILD2-MANIFEST.md). Use that status for games/locations and the weather composite; older planning notes below do not override implemented/tested evidence.

# TableQuest roadmap

## Phase 1 — implemented starter

Slim/Twig/PDO structure; bilingual responsive storefront themed from the team's logo; sample catalogue, menus and locations; session cart/wishlist; database reservations, availability, confirmation, history and cancellation. No real payments or email are sent.

## Phase 2 — accounts, database content and admin

- Replace code-based catalogue and menus with database repositories/migrations: games, translations, genres, locations, menus, tables, opening hours, closures and location game libraries.
- Implemented: register/login/logout, password hashing, database-backed attempt limits, session ID rotation, profile editing with optional phone, account-owned reservations, email verification and password-reset links. Gmail credentials are required for delivery. Remaining: saved addresses, roles and notification preferences.
- Implemented: carts, favorites and reservations persist on the account. All changes and their pages require login; account summaries show upcoming reservations and saved items.
- Admin authorization on every request; CRUD for games, categories, locations, users and menus; dashboard with bookings, orders and low stock.
- Configurable table capacities and closures, special requests and reservation statuses. Atomic reservation modification must retain the old slot if the new slot cannot be acquired.
- Mail service for confirmations, cancellations and reset links with retry/error tracking.

## Phase 3 — store and checkout

- Orders and immutable price snapshots, billing/shipping addresses, shipping methods/rates, taxes and promotions.
- Hosted payment checkout: never collect, store or hash raw credit-card numbers. Store payment-provider identifiers only. Hashing is for passwords.
- Signed, idempotent payment webhooks and transactional stock holds; handle success, failure, expiration, retries, refunds and cancellations.
- Receipts, order confirmation, processing/shipped/delivered/cancelled states, tracking and order history.
- Admin fulfilment, stock quantities/adjustment logs, promotions, release dates and pre-orders.
- Licensed product images, publisher details, similar products and age/player/language/duration filters.

## Phase 4 — integrations and content

- Live weather tied to the restaurant and booking date; clearly show unavailable dates beyond the provider forecast horizon.
- Real addresses, phone numbers, directions/maps, opening hours and accessibility information.
- Blog, business history, reviews and moderation, support/contact form with spam protection and delivery tracking.
- Admin-managed FAQs and business-specific privacy, purchasing, shipping, return and terms policies. Current prototype notices are not launch-ready legal policies.
- Decide on nonessential cookies/analytics and implement consent for the actual integrations.
- Translate dynamic content, dates and email; audit keyboard access, labels, contrast and mobile layouts.

## Before public launch

Use HTTPS and a `public/` document root, private secrets/logs, restricted database credentials, backups, rate limits and authorization checks. Replace all fictional data. Run concurrent booking/inventory tests against the chosen production database and verify the complete payment/email flows.

## Suggested team split

One teammate can own restaurants, menus, table availability and booking administration. The other can own catalogue, inventory, accounts, carts and orders. Share the layout, translations, database conventions and integration reviews.

