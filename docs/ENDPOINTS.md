# TableQuest endpoint map

## Build 1 game operations

| Method | URI | Status |
|---|---|---|
| GET | /api/v1/games | Implemented; verification pending |
| GET | /api/v1/games/{gameId} | Implemented; verification pending |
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