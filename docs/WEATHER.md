# Patio forecasts

The normal booking page uses `GET /api/v1/outing?location=1&date=YYYY-MM-DD&time=18:00`. This combines a location from the database with an Open-Meteo forecast.

## Files

- `templates/booking.html.twig`: booking form and weather panel.
- `public/assets/app.js`: requests the composite and displays the forecast.
- `src/Controller/OutingController.php`: combines the local location and weather response.
- `src/Service/Weather.php`: calls the external provider and processes its forecast.
- `docs/openapi.yaml`: current composite contract.

## Behaviour

Any active positive location ID is accepted. Weather uses the location's stored
latitude/longitude pair; both values must be numeric and within geographic
ranges. Original IDs 1-3 retain their historical city-coordinate fallback when
both stored coordinates are absent. A new location without usable coordinates
degrades to unavailable weather rather than receiving another city's forecast.
Dates beyond the provider's forecast horizon are reported as outside_forecast;
this is separate from a provider outage.

Administrator location POST/PUT accepts optional nullable numeric latitude and
longitude together; invalid or incomplete pairs return 422 before saving.
Omitting both on PUT clears the stored pair. Patio-only PATCH preserves the
existing coordinates. Location reads expose the coordinates as numbers or null.
Column-based installations gain missing nullable coordinate columns on startup;
For older JSON-based installations, follow the [schema migration steps](SCHEMA.md#location-and-order-payload-migration).

The display includes hourly precipitation probabilities for the day and the temperature range for the selected reservation window. Missing values are shown as unavailable. Both English and French are supported.

A successful composite has local location data, weather and degraded:false. If weather fails, the response keeps the location, sets weather:null and degraded:true, and includes a warning. The booking form remains usable.

On Wampoon, if PHP reports cURL error 77 for `/apps/php/extras/ssl/curl-ca-bundle.crt`, set `curl.cainfo` in the PHP configuration used by the web server to the full path of Wampoon's certificate bundle. For this installation the path is `E:/eCommerce/Wampoon/apps/php/extras/ssl/curl-ca-bundle.crt`. Restart Apache after changing its PHP configuration. For a command-line run, pass `-d 'curl.cainfo=E:/eCommerce/Wampoon/apps/php/extras/ssl/curl-ca-bundle.crt'` to PHP instead.

## Walkthrough

1. Sign in and open `/book`.
2. Choose Le Plateau, tomorrow's date and an available time.
3. In browser Network, inspect the `/api/v1/outing` request and its 200 response.
4. Confirm the local location and forecast are displayed.
5. Try an invalid location in Postman: expect 422.
6. Inspect `responses/build2-http.json` for the controlled provider-failure check. This is saved automated evidence, not a live outage demonstration.

The full demonstration is in [BUILD2-WALKTHROUGH.md](BUILD2-WALKTHROUGH.md). Automated coverage is in `tests/weather.php`, `tests/build2.php` and `tests/build2-http.php`.

## Build 3 controlled provider verification

Run `tests/weather-provider.php` with CLI PHP, cURL, PDO SQLite and proc_open.
It starts a loopback-only PHP fixture on a temporary port, uses an isolated
in-memory database, exercises the production transport and parser, and stops
the fixture afterward. No application database configuration or live external
provider is used. Allow about ten seconds for the timeout case.

The 65-check report in [responses/weather-provider.json](responses/weather-provider.json)
covers valid data, malformed JSON, missing data, invalid structure, HTTP 429,
HTTP 503, oversized payloads and a slow response exceeding the eight-second
timeout. Failures retain the location and working reservation operations.
Tests use controlled provider responses, not real quota exhaustion or a live
provider outage. The runner records timings and tested source hashes.

The older `/api/weather` route remains supported; see the [weather contract](weather.openapi.yaml), [Postman collection](TableQuest-Weather.postman_collection.json) and [local environment](TableQuest-Local-Weather.postman_environment.json). The booking page now uses the Build 2 composite. PHP needs cURL and valid HTTPS certificate configuration for live provider access.
