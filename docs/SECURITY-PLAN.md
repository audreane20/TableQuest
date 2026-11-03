# Build 2 security plan

## Roles and ownership

Guests may read public games, locations and outing forecasts. Customers sign in with the existing cookie session and manage their own account, cart, wishlist, orders and reservations. Administrators additionally manage catalogue records. The API obtains administrator membership from the current server-side user; it does not trust a role sent in the body.

Games and locations are shared catalogue resources rather than customer-owned records. Their writes and game editor reads require administrator access. Existing customer order and reservation operations keep their ownership checks. Broader ownership and concurrency testing is tracked for Build 3.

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

## Build 3 tasks

Complete a route-by-route ownership review, concurrent stock/update integrity checks, credentialed cross-origin policy only if deployment needs it, production HTTPS/session configuration review and remaining planned resource APIs. Keep the existing controls active during the course security work. These are specific remaining tasks rather than a claim that Build 2 is production-ready.
