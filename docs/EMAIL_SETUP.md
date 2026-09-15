# Gmail verification and password-reset emails

## Local Gmail setup

1. Open the Git-ignored `config.local.php` in the project root.
2. Fill `mail.username` with the full sending Gmail address.
3. Fill `mail.from_email` with that same address.
4. Fill `mail.password` with a Google **App Password**, not your regular Google password. Remove the spaces Google displays between groups of characters.
5. Keep `smtp.gmail.com`, port `587`, and encryption `tls`.

Google App Passwords require 2-Step Verification and may not be available on some managed or protected accounts. Google instructions: https://support.google.com/accounts/answer/185833

The file is already prepared locally with blank credentials. It is never committed. Teammates can copy `config.example.php` to `config.local.php`, set `mail.transport` to `smtp`, and supply their own credentials.

## Link origin

`app_url` is currently `http://localhost/TableQuest/public`, matching Wampoon. Open links on the computer running Wampoon; localhost will not reach this site from your phone or another computer. Change this to your public HTTPS site origin before deployment. It must include the public subdirectory when applicable. Links deliberately do not use the request's Host header.

Use Wampoon for SMTP testing. A standalone `php -n` development server must load `openssl` as well as `pdo_sqlite` and `mbstring`. Never disable certificate verification to work around SMTP errors.

## Features

- New registrations request a verification email automatically.
- Existing accounts display their verification status and a resend button on My account.
- Verification requires an explicit POST confirmation; opening a link cannot mark an account verified, which avoids email-scanner clicks consuming it.
- Verification tokens expire in 24 hours; password-reset tokens expire in 30 minutes.
- A new link replaces the previous link of the same type. Tokens are hashed in the database and consumed atomically.
- Forgot password is linked from login. All eligible-account, unknown-account and transport-failure responses use the same message. A global missing-mail configuration reports email unavailable.
- Resetting a password invalidates all existing login sessions on their next request. It does not automatically log the user in, change their email, or detach their reservations/cart/favorites.
- Request and resend forms use CSRF protection and share existing per-email and per-IP attempt limits.
- Email verification records ownership of the address; it does not currently block browsing or the account's existing features.
- SMTP errors are logged without email addresses, credentials or links. Failed sends revoke their tokens. Delivery acknowledgement means the SMTP server accepted the message, not that inbox delivery is guaranteed.

## Database

SQLite adds `account_security` and `account_tokens` automatically. Existing accounts start unverified; their passwords and saved data stay intact.

For MySQL, import `db/tablequest-phpmyadmin.sql`, the single file containing all tables. No existing user rows are deleted. The SQLite connection adapts this same file automatically. MySQL imports still require validation against your MySQL instance.

## Test delivery

After entering Gmail credentials, create an account with an inbox you control, open its verification message on this computer, and confirm verification. Then request a reset from `/forgot-password`, choose a new password, and log in again. Check spam if a message is missing. Use the account resend button if verification delivery failed.

The automated tests use a fake transport, so they never send messages to real inboxes. They check expiration, replacement, single use, password changes, session-version invalidation, CSRF, generic reset responses, delivery failure, and English/French templates. Real Gmail delivery cannot be tested until credentials are configured.

Optional development-only transport: set `mail.transport` to `file`. Messages are saved as private JSON files under `var/mail/` instead of being sent. These files contain bearer links and recipient addresses; never publish them, and remove them after local testing. Switch back to `smtp` for Gmail delivery.
