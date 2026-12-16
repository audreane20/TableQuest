# Build 2 manifest

Repository: https://github.com/audreane20/TableQuest

Kiara Bartuccio and Audréane Deschênes | Branch `build2-deliverable`

The [November 5 tests](BUILD2-VERIFICATION.md) used a working copy based on `959bdd9b2bdc191fd5ad1626ab6880e8505bb416`. The table describes that build. The current site also supports location management in **Admin → Locations**.

We used AI assistance during implementation. We grouped the Build 2 changes by requirement below. The [walkthrough](BUILD2-WALKTHROUGH.md) shows how to try each one in the browser and Postman.

| ID | Requirement | Implemented and tested | Limits |
|---|---|---|---|
| B2-01 | Keep both Build 1 reads | We tested a game that exists, a missing ID, a full list and an empty list. | Show both reads in the shop and game details page today. |
| B2-02 | Add, edit and remove games | Admin → Games uses POST, GET, PUT, PATCH and DELETE. Staff can edit descriptions, locations and photos. Removing a game keeps old receipts intact. | In Build 2, staff changed locations through the API. |
| B2-03 | Collections | Game filtering, allowed sorting with ID tie-break, bounded SQL pagination, preserved navigation, empty results and invalid-query checks | Offset pages may drift with concurrent changes; locations retain PHP-side collection processing |
| B2-04 | Common rules | ApiPolicy, safe structured errors/logging, request IDs, prepared values, allowed sort fields, validation and focused role/session/CSRF checks | Full security/performance audit belongs to remaining QA |
| B2-05 | Representations | JSON/XML/YAML input and output, bounded parsing, typed XML, Accept negotiation, Vary, 400/406/413/415/422 | Image upload remains multipart; unversioned routes keep their contracts; see REPRESENTATIONS.md |
| B2-06 | Composition and consumer | /api/v1/outing combines stored location and Open-Meteo. Normal booking page now consumes it; timeout/size limits and explicit degraded responses; controlled-failure HTTP evidence | Weather coordinates cover seeded IDs 1–3 only; forecast horizon shorter than reservation horizon |
| B2-07 | Security preparation and progress evidence | Existing administrator/session/CSRF controls; OpenAPI, Postman collection, schema, draw.io files, walkthrough and automated evidence | Human review, teacher access, external board updates and LEA submission not verified |

## Changes since Build 1

We connected the staff game editor to the API. A game now has separate SQL columns, translated category labels and a row in `game_locations` for each café that carries it. Removing a game from the catalogue keeps its past order items available on receipts.

The booking page and the [PHP client](../bin/php-consumer.php) both call the outing endpoint. When the forecast is unavailable, the response still includes the location.

## Testing and follow-up

The [November 3 integration record](responses/admin-games-integration.json) covers the browser editor and MySQL import. The [November 5 verification record](BUILD2-VERIFICATION.md) covers the automated suites. The [Build 3 manifest](BUILD3-MANIFEST.md) follows up on ownership, stored coordinates, reservations, orders and concurrency.
