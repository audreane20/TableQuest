# Build 2 weather integration

The normal booking page uses `GET /api/v1/outing?location=1&date=YYYY-MM-DD&time=18:00`. This combines a location from the database with an Open-Meteo forecast.

## Files

- `templates/booking.html.twig`: booking form and weather panel.
- `public/assets/app.js`: requests the composite and displays the forecast.
- `src/Controller/OutingController.php`: combines the local location and weather response.
- `src/Service/Weather.php`: calls the external provider and processes its forecast.
- `docs/openapi.yaml`: current composite contract.

## Behaviour

Seeded location IDs 1–3 have forecast coordinates. Newly created locations do not automatically receive coordinates. Dates beyond the provider's forecast horizon are reported as outside_forecast; this is separate from a provider outage.

The display includes hourly precipitation probabilities for the day and the temperature range for the selected reservation window. Missing values are shown as unavailable. Both English and French are supported.

A successful composite has local location data, weather and degraded:false. If weather fails, the response keeps the location, sets weather:null and degraded:true, and includes a warning. The booking form remains usable.

## Walkthrough

1. Sign in and open `/book`.
2. Choose Le Plateau, tomorrow's date and an available time.
3. In browser Network, inspect the `/api/v1/outing` request and its 200 response.
4. Confirm the local location and forecast are displayed.
5. Try an invalid location in Postman: expect 422.
6. Inspect `responses/build2-http.json` for the controlled provider-failure check. This is saved automated evidence, not a live outage demonstration.

The full demonstration is in [BUILD2-WALKTHROUGH.md](BUILD2-WALKTHROUGH.md). Automated coverage is in `tests/weather.php`, `tests/build2.php` and `tests/build2-http.php`.

The older `/api/weather` route remains supported; its separate contract is `weather.openapi.yaml`. The booking page now uses the Build 2 composite. PHP needs cURL and valid HTTPS certificate configuration for live provider access.
