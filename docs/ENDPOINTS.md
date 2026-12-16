# TableQuest API endpoints

All paths below start with `/api/v1`. The [OpenAPI file](openapi.yaml) lists the fields. To try a request, follow the [Build 3 demo](BUILD3-RELEASE.md) or import the [Postman collection](TableQuest-Build3.postman_collection.json).

| Method | Path | Behavior |
|---|---|---|
| GET | /games | Returns the Build 1 list by default. With query parameters, the response includes `data`, `metadata` and `links`. |
| GET | /games/{gameId} | 200 game or 404 |
| POST | /games | Admin + CSRF, JSON/XML/YAML body; 201 and Location |
| PUT | /games/{gameId} | Admin + CSRF; all editable public fields, preserve template fields |
| PATCH | /games/{gameId} | Admin + CSRF; stock integer |
| DELETE | /games/{gameId} | Admin + CSRF; soft delete, 204 |
| GET / POST | /games/{id}/editor or /games/{id}/image | Admin editor data or multipart image upload |
| GET | /locations | Controlled paginated collection |
| GET | /locations/{id} | 200 location or 404 |
| POST / PUT / PATCH / DELETE | /locations or /locations/{id} | Admins can create, edit, change patio access or close a location. A conflict with a confirmed reservation returns 409. Weekly and holiday hours are managed in the admin dashboard. |
| GET | /client-session | Admin only; return CSRF for the existing cookie session |
| GET | /session | Signed-in customer or admin session and CSRF token |
| GET | /locations/{id}/games | Active games available at the location |
| GET / POST | /reservations | List your reservations or book a table |
| GET / PUT / DELETE | /reservations/{id} | Read, edit, or cancel your own reservation |
| GET / PUT | /cart | Read your cart or set an item's quantity |
| GET / POST | /orders | List your orders or confirm checkout with a quote token |
| POST | /orders/quote | Validate the cart and address, hold stock, and return a checkout quote |
| GET | /orders/{confirmation} | Read one of your orders |
| GET | /outing?location=1&date=YYYY-MM-DD&time=18:00 | DB location + Open-Meteo forecast; degraded local-data fallback |

Collection parameters: `name` (substring), `genre` (exact code, games only), `sort` (id/name/priceCents/stock for games; id/name/area for locations), `direction` asc/desc, page 1–100000, limit 1–50. Name max 100 bytes; genre max 64 bytes. Unique ID breaks ties. Unknown, array, invalid or out-of-bounds parameters return 400. Empty matches and beyond-end pages return 200 with empty data. Games use a parameterized SQL substring match with escaped wildcard characters. Locations use PHP case-insensitive substring matching. Unicode comparison can differ by database collation.

Request bodies: JSON, typed XML or YAML (415 otherwise); malformed/non-object input 400; bodies over 64 KiB 413; invalid fields/types 422. Unknown write fields rejected. Authentication 401; admin/CSRF denial 403. Accept supports JSON/XML/YAML (406 otherwise). All failures include an `error` string; `status` and `details` are optional. `X-Request-ID` correlates failures with structured logs; no stack trace is returned. A 204 response has no body. Integer types are required in every format: `"5"` is not `5`. Price is 0–10000000 cents and stock is 0–100000. See [the representation matrix](REPRESENTATIONS.md).

Pass the session CSRF token in `X-CSRF-Token` for authenticated writes. A reservation or order outside the signed-in user's account returns 404. The versioned rules above apply to `/api/v1`. The website uses separate form routes and unversioned endpoints such as `/api/weather`, `/api/availability`, and `/api/cart-stock`.
