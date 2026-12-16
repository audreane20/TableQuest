# TableQuest D4 QA evidence

- [QA plan](TableQuest_QA_Plan.docx)
- [QA report](TableQuest_QA_Report.docx)

We recorded the November 22 manual tests and the later QA-32 weather check in the Word report. The automated suites below share some tests, so adding their totals would count those checks twice.

| QA plan coverage | Evidence included in this folder |
| --- | --- |
| Catalog, administrator workflows, validation, response formats and unsupported media | [Representation and validation results](responses/representations-current.json) and [HTTP results](responses/build3-http.json) |
| Reservations, checkout, permissions, replay, rollback and safe request logging | [SQLite results](responses/build3-sqlite.json) and [HTTP results](responses/build3-http.json) |
| Last table, last item and overlapping ownership changes | [MariaDB results](responses/build3-mysql.json), 325 checks on historical commit `7d62b94` |
| QA-32 weather fallback | [Controlled weather-provider results](responses/weather-provider.json) include successful forecasts, timeouts, rate limits, server errors and malformed responses. The outage checks use a local synthetic provider. |
| Original manual migration, order and reservation evidence, and browser account history | The QA report identifies the original source captures and records the observed results. |

The refreshed SQLite and HTTP reports identify checkout commit `498b3c7`. The weather report identifies the tested files by hash. The representation suite was rerun from the same checkout. The MariaDB JSON listed above is historical evidence.

The November QA report records which cases had limited evidence. The browser check below took place after that report.

## Browser check on December 15, 2026

Codex tested the current working copy through Wampoon's Apache server using a temporary local path, a copy of the SQLite test database and a test customer. The test used the site's booking, shop and account pages. Email was disabled and payment was simulated. This run did not test the regular MariaDB configuration.

| Step | Observed result |
| --- | --- |
| Book Le Plateau for three people indoors on December 23 at 18:00 | Reservation `TQ-5802F8758C` appeared in My reservations with the window preference and note. Available tables fell from five to four. |
| Buy one copy of Catan with delivery and TABLE10 | The review and receipt both showed $59.99 less $6.00, plus $9.95 delivery, $3.20 GST and $6.38 QST. The total was $73.52. |
| Refresh the receipt and check the cart and shop | One order appeared in order history. The cart was empty and stock fell from 11 to 10. |
| Log out and back in | The booking and order were still on My account. Opening the receipt again showed the same total. |
| Cancel the booking | The reservation showed Cancelled, disappeared from upcoming bookings and released the table. Five tables were available again. |

Before cleanup, the test database showed no slots for the cancelled booking and one order `TQ-0533E5EF90058E43` with status Processing and a total of 7,352 cents.
