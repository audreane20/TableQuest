# Brevo saved-template connection

The application supports `mail.transport = brevo`. It uses the sender and subject saved in each Brevo template, sending one recipient per request. The default template IDs are in `config.example.php`:

| Type | English | French |
| --- | --- | --- |
| Customer order confirmation | 1 | 2 |
| Password reset | 3 | 4 |
| Admin order received | 5 | 6 |
| Email verification | 7 | 8 |
| Reservation confirmation, customer | 9 | 10 |
| Reservation confirmation, admin | 19 | 20 |
| Reservation edited, customer | 15 | 16 |
| Reservation edited, admin | 11 | 12 |
| Reservation cancelled, customer | 17 | 18 |
| Reservation cancelled, admin | 13 | 14 |

Reservation notices go to the email address on the booking. The admin and customer labels identify who made the change. The member API selects a template using the signed-in user's role. Both sets of templates link to the customer's reservation history.

The session language determines which version to send. An unchanged edit or repeated cancellation sends no email. If delivery fails, the booking stays saved and the application logs the failure without personal details. Only order emails have a retry queue.

## Get your key

In Brevo, open your account menu → Settings → SMTP & API → API Keys & MCP → Generate new API key. Name it TableQuest. A regular API key is sufficient; do not enable the MCP option. Copy it privately when shown. Keep it out of Git.

## Configure locally

Inside the existing `mail` array in the ignored `config.local.php`, set:

```php
'transport' => 'brevo',
'brevo_api_key' => 'PASTE_YOUR_KEY_HERE',
```

Change the existing transport entry rather than adding a duplicate. Preserve the remaining configuration. Override individual template IDs in `mail.templates` if your Brevo account uses different numbers. Alternatively, set the TABLEQUEST_BREVO_API_KEY environment variable and omit the local key entry.

PHP needs cURL and valid HTTPS certificates. Keep certificate verification enabled. `app_url` must match the website address; localhost links only work on the machine hosting TableQuest.

After configuration, request verification/password reset for an account you control. Place a test order only with a customer inbox and admin inboxes you control. Check Brevo transactional logs and those inboxes. Successful API acceptance is not a guarantee of inbox delivery. Existing order failures can be retried from the admin order page.

Customer orders include formatted amounts. Admin parameters contain only order reference/status, items/quantities, buyer contacts, shipping information, notes and the admin link. No card data is sent. Account messages use the existing short-lived token links. Template language follows the saved order/account request language.

No live email was sent during implementation. Tests substitute the HTTP transport. A transport failure returns false so existing failed-send/retry and account-token handling remain in place.

Sources: [Create a Brevo API key](https://help.brevo.com/hc/en-us/articles/209467485-Create-and-manage-your-API-keys), [transactional template API](https://developers.brevo.com/docs/send-a-transactional-email).
