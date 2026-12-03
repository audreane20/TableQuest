# TableQuest D4 QA evidence

- [QA plan](TableQuest_QA_Plan_.docx)
- [QA report](TableQuest_QA_Report.docx)

The Word report records the November 22 manual run and the later QA-32 weather fallback result. The automated runs below supplement that record. Their counts come from separate suites with overlapping coverage.

| QA plan coverage | Evidence included in this folder |
| --- | --- |
| Catalog, administrator workflows, validation, response formats and unsupported media | [Representation and validation results](responses/representations-current.json) and [HTTP results](responses/build3-http.json) |
| Reservations, checkout, permissions, replay, rollback and safe request logging | [SQLite results](responses/build3-sqlite.json) and [HTTP results](responses/build3-http.json) |
| Last table, last item and overlapping ownership changes | [MariaDB results](responses/build3-mysql.json), 325 checks on historical commit `7d62b94` |
| QA-32 weather fallback | [Controlled weather-provider results](responses/weather-provider.json) include successful forecasts, timeouts, rate limits, server errors and malformed responses. The outage checks use a local synthetic provider. |
| Original manual migration, order and reservation evidence, and browser account history | The QA report identifies the original source captures and records the observed results. |

The refreshed SQLite and HTTP reports identify checkout commit `498b3c7`. The weather report identifies the tested files by hash. The representation suite was rerun from the same checkout. The MariaDB JSON listed above is historical evidence.

The latest HTTP run and the earlier account-history checks used a temporary test server. Full booking and checkout through the regular Wampoon browser URL remain unverified. The QA report notes the individual manual cases with limited evidence.
