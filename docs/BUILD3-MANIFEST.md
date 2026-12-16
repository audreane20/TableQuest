# Build 3 manifest

Kiara Bartuccio and Audréane Deschênes | [TableQuest](https://github.com/audreane20/TableQuest) | Branch `build3`

We used AI assistance during implementation. This summary covers our November 2026 work based on commit `1af0f6c6bfd6ea5db9eef2151eb5e0e2683ceeb8`. The [Build 2 manifest](BUILD2-MANIFEST.md) covers the earlier catalogue work. We recorded the later tests of the combined site in [D4 evidence](D4-EVIDENCE.md).

## Requirements

| ID | What we built | How to check it |
| --- | --- | --- |
| B3-01 | Kept the original game reads and pages. The games endpoint returns an array when called without query parameters. | [Build 1 demo](BUILD1-GUIDE.md) |
| B3-02 | Added reservation creation, updates and cancellation, cart updates, order quotes and confirmation, order history and games by location. | [Endpoint list](ENDPOINTS.md) |
| B3-03 | Added date and status filters, page limits, counts and navigation links. We filter by account before counting or paging. | [Member API tests](../tests/build3.php) |
| B3-04 | The session supplies the role and CSRF token. Requests for another customer's reservation or order return 404. | [Access rules](SECURITY-PLAN.md) and [HTTP results](responses/build3-http.json) |
| B3-05 | Added member operations in JSON, XML and YAML. HEAD keeps the GET status and headers. Logs use request IDs and redact resource identifiers. | [Format matrix](REPRESENTATIONS.md) and [SQLite results](responses/build3-sqlite.json) |
| B3-06 | Added transaction retries, rollback checks and protection against duplicate order confirmations. | [MariaDB concurrency results](responses/build3-mysql.json) |
| B3-07 | Locations can store coordinates. The booking page still works if the forecast provider times out or returns invalid data. | [Weather tests](WEATHER.md) |
| B3-08 | Updated the [API contract](openapi.yaml) and [Postman collection](TableQuest-Build3.postman_collection.json). | The automated tests cover all nine input and output format pairs. The manual checks covered selected requests, including a YAML response with status 200. |
| B3-09 | Documented installation, the customer demo, database checks and deployment steps. | [Release guide](BUILD3-RELEASE.md) |

## What the tests cover

The November 16 runs recorded 460 application checks, 271 SQLite checks, 325 MariaDB checks, 85 HTTP checks, 43 representation checks and 65 provider checks. Some suites share tests. The [D4 evidence index](D4-EVIDENCE.md) identifies which reports were refreshed later.

For the ownership test, one connection changes the reservation owner while another tries to edit it. The writer locks the reservation before replacing its slots and checks ownership again. After the reassignment commits, the original owner's edit fails and the slots stay intact. The other two concurrency tests cover the last table and the last item in stock.

The tests leave several cases open, including staff stock edits during checkout, simultaneous stock holds and repeated checkout deadlocks. Offset pagination can shift when rows change between requests. The provider tests use a local server. Live deployment, independent review, teacher access and the LEA receipt require separate confirmation.
