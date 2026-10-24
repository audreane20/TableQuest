# TableQuest endpoint map

## Reservation weather

GET `/api/weather` is implemented for location/date/time forecasts. See [weather behavior and Wampoon/Postman checks](WEATHER.md) and [Swagger contract](weather.openapi.yaml). Live provider and browser verification are pending.

## Build 1 game operations

| Method | URI | Status |
|---|---|---|
| GET | /api/v1/games | Verified 200 array, populated and empty, 2026-10-12 |
| GET | /api/v1/games/{gameId} | Verified 200 object and unknown-ID 404, 2026-10-12 |
| POST | /api/v1/games | Planned — Build 2 |
| PATCH | /api/v1/games/{gameId} | Planned — Build 2 |
| DELETE | /api/v1/games/{gameId} | Planned — Build 2 |

## Other planned resources

Reservations, restaurant locations, orders and users remain
project resources. Their exact operation map and implementation
status must be maintained by their assigned owners.

## Public game object

- id: integer
- name: string
- priceCents: integer
- genre: string
- stock: integer

The collection returns an array of these objects.
A missing individual game returns 404 with an error object.
