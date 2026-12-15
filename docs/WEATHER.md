# Patio forecasts

When a customer picks a café, date and time, the booking page calls `GET /api/v1/outing?location=1&date=YYYY-MM-DD&time=18:00`. We use the same request for the café details and the forecast so the page can still show the address if Open-Meteo is down.

## What the customer sees

The forecast shows the selected day and two days on either side. The rain chart covers the day. The temperature uses the two hours of the booking. For a 6 pm booking, we use the 6 pm and 7 pm readings. The page works in English and French.

| Situation | API result |
| --- | --- |
| Forecast available | The response includes the café, the forecast and `degraded: false`. |
| Date too far ahead | The forecast status is `outside_forecast`. The customer can still book. |
| Weather service unavailable | The API keeps the café details and returns `weather: null`, `degraded: true` and a warning. The booking form still works. |

## How we find the café

We look up the active location by its positive ID and use its latitude and longitude. The first three locations have default coordinates if both fields are missing. For a new café without usable coordinates we show that the forecast is unavailable.

When staff add or edit a location, the API accepts both coordinates together as numbers in range or both as null. An incomplete or invalid pair returns 422. Leaving both out of a PUT clears the coordinates. A PATCH that only changes patio availability keeps them.

The app adds missing coordinate columns at startup. Older databases that still store locations as JSON need the [schema migration](SCHEMA.md#location-and-order-payload-migration) first.

## Where to find the code

[The booking form](../templates/booking.html.twig) passes the date and time to [app.js](../public/assets/app.js). [OutingController](../src/Controller/OutingController.php) looks up the café and calls [Weather](../src/Service/Weather.php). The response fields are in [OpenAPI](openapi.yaml).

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
