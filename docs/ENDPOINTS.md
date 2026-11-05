# Implemented API endpoints — Build 2

Base: `/api/v1`. See [OpenAPI](openapi.yaml), [setup/demo](BUILD2-WALKTHROUGH.md), [manifest](BUILD2-MANIFEST.md), and [Postman requests](TableQuest-Build2.postman_collection.json).

| Method | Path | Behavior |
|---|---|---|
| GET | /games | Original Build 1 array when no query; controlled collections use data/metadata/links |
| GET | /games/{gameId} | 200 game or 404 |
| POST | /games | Admin + CSRF, JSON/XML/YAML body; 201 and Location |
| PUT | /games/{gameId} | Admin + CSRF; all editable public fields, preserve template fields |
| PATCH | /games/{gameId} | Admin + CSRF; stock integer |
| DELETE | /games/{gameId} | Admin + CSRF; soft delete, 204 |
| GET | /locations | Controlled paginated collection |
| GET | /locations/{id} | 200 location or 404 |
| POST / PUT / PATCH / DELETE | /locations or /locations/{id} | Create/edit/patio change/soft delete, same admin rules |
| GET | /client-session | Admin only; return CSRF for the existing cookie session |
| GET | /outing?location=1&date=YYYY-MM-DD&time=18:00 | DB location + Open-Meteo forecast; degraded local-data fallback |

Collection parameters: `name` (substring), `genre` (exact code, games only), `sort` (id/name/priceCents/stock for games; id/name/area for locations), `direction` asc/desc, page 1–100000, limit 1–50. Name max 100 bytes; genre max 64 bytes. Unique ID breaks ties. Unknown, array, invalid or out-of-bounds parameters return 400. Empty matches and beyond-end pages return 200 with empty data. Games use a parameterized SQL substring match with escaped wildcard characters. Locations use PHP case-insensitive substring matching. Unicode comparison can differ by database collation.

Request bodies: JSON, typed XML or YAML (415 otherwise); malformed/non-object input 400; bodies over 64 KiB 413; invalid fields/types 422. Unknown write fields rejected. Authentication 401; admin/CSRF denial 403. Accept supports JSON/XML/YAML (406 otherwise). All failures include an `error` string; `status` and `details` are optional. `X-Request-ID` correlates failures with structured logs; no stack trace is returned. A 204 response has no body. Integer types are required in every format: `"5"` is not `5`. Price is 0–10000000 cents and stock is 0–100000. See [the representation matrix](REPRESENTATIONS.md).

Existing unversioned `/api/weather`, `/api/availability`, `/api/cart-stock` and website form routes keep their existing contracts. The broad planned resources in `openapi-planned.yaml` are not evidence of implemented operations. Remaining planned resource contracts are scheduled for Build 3; implemented format coverage is listed in REPRESENTATIONS.md.
