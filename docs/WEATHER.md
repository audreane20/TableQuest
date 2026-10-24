# Reservation weather

Current display: precipitation is graphed for the entire day (midnight to midnight, hourly chance, 0–100%). Temperature low/high are calculated only from the two hourly forecasts in the selected reservation window, exposed as `reservationLowC` and `reservationHighC`. Missing window temperatures are labelled unavailable. `hours` contains the full day's precipitation probabilities. This supersedes the earlier display descriptions below. Each bar has a hover label with its hour and percentage; the graph also has a screen-reader description.

## Daily temperatures and precipitation times

Update: precipitation details now display directly for only the selected two-hour reservation window on each card (for example 18:00–20:00 includes the 18:00 and 19:00 hourly probabilities). The daily low/high remain. The `hours` array is limited to this window; the full-day expander described below is superseded.

Each card now shows the provider's daily minimum and maximum temperatures, daily condition icon and maximum precipitation probability. These are daily forecasts, rather than the temperature/condition at the reservation hour. “At what times?” expands a local-time hourly list of rain/snow probabilities for that day, including 0% hours. Missing probabilities display a dash. Probabilities are forecasts, not promises that precipitation will occur. English and French labels are supported.

Available day objects additionally expose `lowC`, `highC`, `dailyWeatherCode`, `dailyPrecipitationProbability`, and `hours` (`time` in HH:MM, `precipitationProbability` as a percentage or null). Missing daily temperatures are labelled unavailable instead of being inferred from the reservation-hour temperature. The existing reservation-hour fields remain for compatibility.

The reservation form automatically requests weather when its location, date or time changes. It shows the hourly temperature in Celsius, WMO condition description and precipitation probability. English and French are supported. Forecasts never prevent booking or guarantee patio availability.

The form displays five cards: two days before the reservation, the selected day, and two days after. Each forecast uses the selected reservation time. The selected day is highlighted; dates use readable localized text such as “Thu, October 29th”. Past days and days beyond the provider horizon show an explicit unavailable label. On narrow screens the cards scroll horizontally. The provider is queried once for the available portion of the five-day range.

Successful responses include a `days` array of five objects with `date`, `selected`, and `status` (`available`, `past`, `outside_forecast`, or `unavailable`). Available entries also contain `temperatureC`, `precipitationProbability`, and `weatherCode`. The top-level status describes the selected day; available neighbouring days can still appear when the selected day is beyond the horizon. Entire ranges beyond the horizon make no provider call.

Open-Meteo supplies the forecast, with attribution in the form. No API key is needed for this non-commercial student prototype. Provider documentation: https://open-meteo.com/en/docs

The fictional Montréal locations use Montréal city coordinates (45.5019, -73.5674); Saint-Roch uses Québec City (46.8139, -71.2080). These are explicitly labelled city-area estimates, not forecasts geocoded to fictional street addresses. Times use America/Toronto. Replace these coordinates when real restaurants are selected.

## Endpoint

GET `/api/weather?location=1&date=YYYY-MM-DD&time=18:00`

- `location`: 1, 2 or 3.
- `date`: a real date from today through 90 days ahead.
- `time`: 12:00, 14:00, 16:00, 18:00 or 20:00.
- 200 `status: available`: date, time, area, source, temperatureC, precipitationProbability, weatherCode.
- 200 `status: outside_forecast`: valid booking date more than 15 days ahead; no provider call or invented forecast.
- 422 `status: invalid`, `error: invalid_booking`: invalid input.
- 503 `status: unavailable`, `error: weather_unavailable`: provider/network failure, missing cURL or missing forecast values. Booking remains usable.

Requests run server-side with HTTPS verification and an eight-second timeout. Only city coordinates and forecast dates go to the provider; account/contact details do not. Changes do not add database tables or change reservation/order records.

## Wampoon/browser/Postman checks

1. Keep Apache and MySQL managed by Wampoon. Sign in at `http://localhost/TableQuest/public/`, then open **Reserve**.
2. Select tomorrow and a reservation time. The weather panel should show the selected city, date/time, conditions, Celsius temperature and precipitation probability.
3. Change the time and switch between Montréal and Saint-Roch. The panel updates. Indoor reservations also show weather.
4. Choose a date 20 days ahead: the panel explains that the forecast is not available yet. The reservation form remains usable.
5. Switch to French and repeat. Without JavaScript, the form remains usable with a weather explanation.
6. In Postman, send GET to `http://localhost/TableQuest/public/api/weather?location=1&date=YYYY-MM-DD&time=18:00`, replacing the date with tomorrow. Check 200 and the available fields. Use `location=99` or `date=2026-02-30` to check 422. A date 20 days ahead should return 200/outside_forecast.
7. Open `docs/weather.openapi.yaml` in Swagger Editor to inspect the contract. Use Postman for local calls if Swagger's hosted editor blocks access to localhost.

Automated checks use synthetic provider responses and in-memory databases, including invalid queries, location selection, distant dates, outages and missing data. Actual provider connectivity and the signed-in browser display must also be checked locally. Wampoon PHP needs cURL and working DNS/HTTPS certificate configuration; TLS verification must stay enabled.
