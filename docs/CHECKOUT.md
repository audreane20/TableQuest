# Checkout and orders

Customers sign in, review their cart, enter an address and confirm the order. Checkout holds stock for 15 minutes. Refreshing the page keeps the original expiry time. The website uses test card details and never charges a card.

## Addresses and totals

Customers can type an address or use Google Places when a server key is configured. Editing a suggested address switches back to manual validation. Billing addresses must be in Canada and delivery is limited to Québec.

Pickup is free. Delivery costs $9.95. The code `TABLE10` takes 10% off the merchandise subtotal. The server calculates GST and QST separately on the discounted subtotal plus shipping. All amounts are stored in cents.

For example, two copies of Catan at $59.99 each come to $119.98. With the discount and delivery, the order total is $135.59.

| Receipt line | Amount |
| --- | ---: |
| Merchandise | $119.98 |
| Discount | −$12.00 |
| Shipping | $9.95 |
| GST | $5.90 |
| QST | $11.76 |
| Total | $135.59 |

## Confirmation and tracking

The server checks prices and stock again before saving. One transaction creates the order, copies each item's name, price and quantity, queues email notifications, deducts stock and clears the cart. If the cart or price changes, the customer reviews the updated order. Submitting the same confirmation token twice returns the original order.

The website validates a 16-digit test card number, expiry date and security code. Card details are discarded after validation. Receipts retain the accepted contact and address fields.

Customers can open receipts under **My Orders**. Staff can update tracking and retry failed notifications under **Admin → Orders**. A failed email leaves the order in place.

| Method | Status sequence |
| --- | --- |
| Delivery | Processing → Shipped → Delivered |
| Pickup | Processing → Ready → Completed |

When staff mark a delivery as shipped or delivered without entering a tracking reference, the site uses the order confirmation code. Tracking is internal to TableQuest.

## Setup and testing

To enable address suggestions, set `google_places_key` at the top level of `config.local.php`. PHP needs cURL and a working certificate bundle. For order confirmations, follow the [email setup](EMAIL_SETUP.md) or [Brevo setup](BREVO_SETUP.md).

Run `php tests/run.php` for checkout, stock holds, totals, rollback, ownership, tracking and email checks. The tests use SQLite, simulated address responses and a test mail transport. To check a live integration, use test accounts and inboxes you control.

## Moving orders from SQLite to MySQL

The October 15 transfer verified all 15 tables, including five orders, five order items and ten notification rows. The transfer copied notification history without resending messages.

For a new transfer, pause writes and verify a backup. The source file is `var/tablequest.sqlite`. Import the schema into a new empty target, adjusting both CREATE DATABASE and USE. Set `TABLEQUEST_MYSQL_DSN`, `TABLEQUEST_MYSQL_USER` and `TABLEQUEST_MYSQL_PASSWORD`, then run `php bin/migrate-sqlite-to-mysql.php`. The script refuses a populated target and rolls back failed copies. Check the transferred rows before switching the local configuration.

## Sources

- [Calculating GST and QST (Revenu Québec)](https://www.revenuquebec.ca/en/businesses/consumption-taxes/gsthst-and-qst/collecting-gst-and-qst/calculating-the-taxes/)
- [Google Places Autocomplete (New)](https://developers.google.com/maps/documentation/places/web-service/place-autocomplete)
- [Google Place Details (New)](https://developers.google.com/maps/documentation/places/web-service/place-details)
- [Google Places attribution and usage policies](https://developers.google.com/maps/documentation/places/web-service/policies)
