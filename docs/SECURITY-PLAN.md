# API access and security

## Roles and ownership

Guests can browse games, look up cafés and check the patio forecast. Once customers sign in, their session identifies which cart, wishlist, bookings and orders they can use.

Only staff can open the game editor or change games and locations. We check the account on the server, so adding an admin role to a request won’t grant access. We tested ownership with two customer accounts and also checked simultaneous edits. The results are in [D4 QA evidence](D4-EVIDENCE.md).

## Route policy

| Routes | Access |
|---|---|
| GET games and locations collections and items | Public |
| GET outing | Public with bounded location date and time |
| GET client-session and game editor | Authenticated administrator |
| POST PUT PATCH DELETE games and locations | Administrator plus valid X-CSRF-Token |
| POST game image | Administrator plus valid X-CSRF-Token and validated upload |
| Existing customer account order reservation flows | Existing session and ownership controls |

Use 401 when a session is missing and 403 when the role or CSRF token is insufficient. Same-origin clients send the session cookie. CORS currently permits public cross-origin reads; this is not a credentialed cross-origin editing setup. The provided client is served from the same origin.

## Shared safeguards

Session cookies are HttpOnly with SameSite Lax; Secure is enabled under HTTPS. The application keeps the existing password hashing, session rotation, blocked-user and session-version checks. No bearer-token authentication was added. Values are parameterized, sortable identifiers are allowlisted, page size is bounded and writes reject unknown fields. API bodies are read up to 64 KiB and decoded before field validation. XML DTDs/entities and YAML aliases/custom object tags are rejected.

ApiPolicy returns safe errors and a random request ID. Logs contain request ID, method, path, status and elapsed milliseconds. They omit bodies, query values, passwords and cookies. Do not include session tokens or private configuration in screenshots or exported requests.

## Member operations

GET `/api/v1/session` supplies a customer or administrator's current identity, server-derived role and CSRF token. All new `/cart`, `/reservations` and `/orders` routes are scoped to that signed-in account; administrators do not receive cross-customer access through these member routes. Missing/blocked/revoked sessions are rejected by the public entry point. Writes also require X-CSRF-Token. Ownership/role fields are rejected in inputs. Cross-user item reads/updates/cancellations return 404; owned collections use SQL ownership predicates before counting/pagination. The existing HTML login, password hashing, logout, session rotation and session-version policy remain in use.

Quote POST validates the signed-in cart and address and establishes a stock hold through the existing model. Confirm POST consumes only the same session's reviewed token. It is a course/demo checkout, not real payment processing. Replays of the token return the original confirmation without consuming stock again. Safe application logs redact path IDs and never log session or checkout bodies. The API applies no-store in the shared policy. See [D4 QA evidence](D4-EVIDENCE.md) for executed adversarial/SQL/HTTP checks and the concurrency/deployment checks still pending.
