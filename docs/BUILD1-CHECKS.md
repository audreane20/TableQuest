# Build 1 checks

> Historical report from 2026-10-10, preserved as supplied. For the current independently rerun checks, see [BUILD1-GUIDE.md](BUILD1-GUIDE.md) and [actual HTTP results](responses/build1-current.json). This historical commit is not confirmed as the submitted commit.

Tester: Kiara Bartuccio
Date: 2026-10-10
Tested commit SHA: git rev-parse HEAD 5b0debacabcd2fa6237ec1b0acaf4223796f06f8

| Check | Database | Expected | Actual | Pass/fail |
|---|---|---|---|---|
| GET /api/v1/games/1 | tablequest | 200; Catan object | 200; Catan object with id 1 and priceCents 5999 | Pass |
| GET /api/v1/games/999999 | tablequest | 404; Game not found | 404; {"error":"Game not found"} | Pass |
| GET /api/v1/games | tablequest | 200; six seeded games | 200; six games matching the seed data | Pass |
| GET /api/v1/games | tablequest_build1_empty | 200; [] | 200; [] | Pass |

- [Postman collection](TableQuest-Build1.postman_collection.json)
- [Existing-item response](responses/existing-game-200.json)
- [Missing-item response](responses/missing-game-404.json)
- [Populated-list response](responses/populated-list-200.json)
- [Empty-list response](responses/empty-list-200.json)

## Database/list/item agreement

- Database row: id 1, name Catan, price 5999, deleted 0.
- List response: id 1, name Catan, priceCents 5999.
- Item response: id 1, name Catan, priceCents 5999.
- Result: The database row, list response and item response agree.

## Browser checks

- Collection displayed: Pass — the page displayed all six seeded games.
- Selected item displayed: Pass — selecting ID 1 displayed Catan with priceCents 5999.
- Missing-item feedback displayed: Pass — requesting ID 999999 displayed game not found.
- Empty-state feedback displayed: Pass — using tablequest_build1_empty displayed no games available.

## Fixture restoration

- Local configuration restored to tablequest: Yes — the DSN database name was changed back to tablequest.
- PHP restarted: Yes — the server was stopped and restarted after restoring the configuration.
- Populated collection verified again: Pass — the six seeded games displayed again.

## Saved evidence

Link saved requests, response bodies and screenshots here.

Populated-list check:
- Request: GET /api/v1/games
- Actual status: 200
- Actual body: games array; see responses/populated-list-200.json
- Result: Pass
