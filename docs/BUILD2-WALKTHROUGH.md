# Build 2: website demonstration and tests

Use Wampoon, your browser, phpMyAdmin, Postman and an OpenAPI viewer. No terminal is needed for this walkthrough. The normal website is the demonstration: a separate Build 2 page is not required.

This checklist follows the seven project requirement groups in BUILD2-MANIFEST.md. Those groups organize the course guide; they are not a new teacher-issued grading rubric. The supplied course guide calls for broader operations, collection controls, representations and composition in Build 2, with agreed coverage and hardening completed in Build 3. Confirm any additional LEA instructions before submitting.

## 1. Open the project and inspect the database

1. Keep the USB connected. In Wampoon, confirm Apache and MariaDB both show Running. If either fails, resolve that first; do not delete database files.
2. Open http://localhost/TableQuest/public/ and sign in with your administrator account.
3. Open http://localhost/TableQuest/public/admin?tab=games . This is the real game management page used below.
4. In phpMyAdmin, select **tablequest → games → Browse**. You should see separate fields such as name, price, stock and genre. Game details are no longer stored in one JSON data column.
5. UNO's genre should be `classic-card-games`. In **genres → Browse**, that code has the readable English and French labels. A code connects each game to its translated category; the website displays the label.
6. Open the schema and ER diagram in the repository. Explain the game primary key and the game_locations composite key and links. Existing order_items preserve receipt details independently of later catalogue edits.
7. Press **F12 → Network**, select **Fetch/XHR**, and enable **Preserve log**. Keep this open during the website tests. Click a request to inspect its method, URL, status, payload and response.

Do not empty the games table, reimport the full schema, or modify UNO to perform tests. Use a disposable demo game.

## 2. B2-01: keep both Build 1 reads working

Open these addresses in separate browser tabs, or send GET requests in Postman:

| Address after http://localhost/TableQuest/public | Expected |
|---|---|
| /api/v1/games | 200, JSON array containing the catalogue |
| /api/v1/games/1 | 200, one game object if ID 1 exists |
| /api/v1/games/999999 | 404, clear safe error |

If ID 1 was deliberately removed, choose an existing ID from the collection. Compare that game's ID, name, price and stock between phpMyAdmin, the collection and the individual response. The API calls price `priceCents`; the SQL column is `price`. For example 2500 means CAD 25.00.

Also open the website shop and an individual game. The original /build1 page remains available for demonstrating the original JavaScript read flows; it is not the Build 2 game editor.

An empty collection is different from a missing item. Step 4 tests an empty filtered collection without deleting data. The original isolated empty-table fixture is covered in saved Build 1 evidence.

## 3. B2-02: create, read, edit, change stock and remove through the website

1. On **Admin → Games**, click **+ Create**.
2. Enter a disposable game. Example: name **Build 2 demo**, players **2–4**, duration **20**, publisher **TableQuest Demo**, languages **EN / FR**, price **2500**, stock **3**, age **7**. Choose an existing genre, such as Family, and a location. Complete all four required English/French description and contents fields with short demo text. A photo is optional.
3. Click **Save**. In Network, find **POST /api/v1/games**: expect **201**. An optional photo produces a separate upload request. Note the returned game ID.
4. Open the new game from the admin list. In Network, the editor request is **GET /api/v1/games/ID/editor**, **200**. Change its name to **Build 2 edited** and price to **2700**, then Save. Expect **PUT /api/v1/games/ID**, **200**.
5. Back in the list, change only its stock to **5** and click the row's Save button. Expect **PATCH /api/v1/games/ID**, **200**.
6. Refresh the page. Read **/api/v1/games/ID** and inspect the same row in phpMyAdmin. Name, price and stock must agree. Refreshing proves the change persisted beyond the form.
7. Keep this game until the format tests in step 6. Then edit it, expand **Remove game**, check the confirmation box and click **Remove game**. Expect **DELETE /api/v1/games/ID**, **204** with no body. A subsequent GET must return **404**, and it must disappear from the catalogue.

Removal is soft deletion. Previous receipt lines stay preserved; it does not delete past orders. Locations also have API CRUD operations covered by automated tests; the ordinary games editor is the main website CRUD demonstration.

## 4. B2-03: filter, sort, paginate and validate collection queries

On **Admin → Games**:

1. Search **Catan**, click Filter: only matching names appear.
2. Reset. Choose **Classic Card Games** and Filter: UNO should appear with its readable category label.
3. Reset. Select **Price**, **Ascending**, and **5 games per page**. Click Filter. Prices must ascend. With more than five active games, click Next. Check that the filters, sorting and page size remain selected. The last page must not offer a further next page.
4. Search **NO_MATCH_BUILD2**: the page must display its empty state. In Network, expect **200**, `data: []`, and metadata showing zero matches. Naming a Postman request “Empty list” does not make the database empty; the unmatched filter does.
5. Send GET **/api/v1/games?limit=51** in Postman: expect **400** because the maximum is 50.

Bare /games retains the original array. A request with collection parameters returns an envelope containing data, metadata and links. Filtering, sorting and pagination for games run in SQL with allowed fields and bound filter values.

## 5. Prepare Postman, then test shared rules (B2-04)

1. In Postman select **Import → Files** and open **docs/TableQuest-Build2.postman_collection.json** from the USB project. Use the updated collection rather than an older imported copy.
2. Click the collection → **Variables**. Confirm `baseUrl` is **http://localhost/TableQuest/public**, with no final slash. Enter your administrator email/password in local values only. Do not share or export populated credentials.
3. Send **Login form (get CSRF)**, **Log in**, then **Administrator client session**, in that order. The scripts capture the form token and API CSRF token. Postman's cookies are separate from your browser's cookies.
4. Set `gameId` to your disposable website-created game ID when using individual read/format requests. If you run the whole collection, its Create demo request instead creates its own disposable game and its final requests remove that game.
5. Inspect a response's **Headers**: find **X-Request-ID** and **Vary: Accept**.
6. Use the collection's **Validation — 422** request: stock supplied as text instead of an integer should produce **422** with a useful safe error. Other checks below use a duplicate of the stock PATCH request so you retain the working original.

| Test | How | Expected |
|---|---|---|
| Wrong CSRF | Replace X-CSRF-Token with `wrong` | 403 |
| Unsupported body type | Authenticated PATCH with Content-Type text/plain and a non-JSON body | 415 |
| Anonymous access | Open /api/v1/client-session in an incognito browser | 401 |
| Unknown API item | GET /api/v1/games/999999 | 404 |
| Invalid collection limit | GET /api/v1/games?limit=51 | 400 |

Restore valid headers after negative checks. Errors must not disclose SQL, passwords or stack traces. Request IDs correlate response and structured server log. Wampoon's startup panel is not necessarily the PHP request log. The configured PHP error log is under Wampoon **apps/temp/php_logs/php_error.log**; open it through File Explorer or the relevant Configs/Logs menu and locate the same request ID.

Prepared values, allowed sort identifiers, common validation/errors and structured logging are implemented. Passing these focused checks does not establish a complete security audit.

## 6. B2-05: formats, negotiation and the API contract

1. In Postman GET **/api/v1/games/ID** with **Accept: application/json**: expect **200**, JSON and application/json.
2. Duplicate it and use **Accept: application/xml**: expect **200**, XML and application/xml. Compare the same ID, name, priceCents, genre and stock across both responses.
3. Send the collection's unsupported Accept request: **text/csv** returns **406**. Then request **application/yaml** and expect **200** with the same game values.
4. Import **docs/openapi.yaml** into your OpenAPI/Swagger viewer. Check the server is **http://localhost/TableQuest/public/api/v1**. Inspect the item and collection reads, POST, PUT, PATCH, DELETE, the outing composite, required parameters, request schemas and documented response codes. Compare them to the real Network/Postman results.

Current versioned coverage: JSON/XML/YAML request bodies and responses, with the image upload exception documented in REPRESENTATIONS.md. Check the same values and types across all three formats.

To demonstrate input formats, keep the test game and send these Postman requests before removing it:

1. Select **XML stock PATCH**. Set `Content-Type: application/xml` and `Accept: application/json`. The raw body is `<request type="object"><stock type="integer">7</stock></request>`. Expect 200 and stock 7.
2. Select **YAML stock PATCH**. Set `Content-Type: application/yaml` and `Accept: application/json`. The raw body is `stock: 7`. Expect 200 and stock 7.
3. Change the YAML value to `stock: "7"`. Expect 422 because stock must be an integer. Restore the valid request afterward.
4. Read the game again to confirm persistence. Content-Type describes the body you send; Accept chooses the response format. They can be different.

The representation suite also tests the complete create/read/PUT/PATCH/DELETE workflow in all three formats, including nested details, French text and location arrays. No main-database game is changed by those automated tests.

Now remove only your disposable game using step 3. Confirm DELETE 204 and read-after-delete 404.

## 7. B2-06: composite service on the normal booking page

1. Open **http://localhost/TableQuest/public/book** and sign in if required.
2. Select an existing seeded location, such as Le Plateau, a near-future date (tomorrow), and an available time. Do not submit a reservation just to test weather.
3. In Network, inspect **GET /api/v1/outing?location=...&date=...&time=...**. The website booking weather now consumes this Build 2 composite.
4. When Open-Meteo is available, expect **200**, local location details, weather information and **degraded: false**. The page should display the location and forecast.
5. For the Postman **Composite date** request, set `outingDate` to tomorrow in **YYYY-MM-DD**, then Send. Check both the local and external source information.
6. Use an invalid location ID to test validation: expect **422**.
7. Inspect the saved controlled-failure evidence in **docs/responses/build2-http.json**. Its isolated HTTP test forces an upstream failure: expect local location data retained, **weather: null**, **degraded: true**, and an explicit warning. If a real provider failure occurs while using the website, the page retains the location name and explains forecast unavailability.

An out-of-forecast date is a separate case, not proof of a provider outage. The booking window is longer than the forecast horizon. Do not label that result as a failed provider. Weather coordinates currently support seeded location IDs 1–3; newly created locations do not automatically gain coordinates. Saved failure evidence is an automated test, not a claim that you caused a live outage manually.

## 8. B2-07: evidence, review and submission

1. Save screenshots showing the real admin page and Network request for create/edit/stock/remove, collection navigation, JSON/XML comparison and booking composite. Hide credentials, cookies and CSRF tokens before sharing.
2. Record expected and actual status/output. The automated suites are separate supporting evidence: 453 regression checks, 48 Build 2 API checks, 23 admin-game API checks, 17 game-column migration checks, 9 readable-genre checks and 21 HTTP checks and 43 additional representation checks (614 total). They mainly use isolated SQLite data; they do not replace a live MySQL website walkthrough.
3. Show **docs/SCHEMA.md**, the checked-in draw.io diagrams, **docs/openapi.yaml**, the Postman collection and **docs/BUILD2-MANIFEST.md**. Identify completed, partial and deferred work.
4. On GitHub select branch **build2-deliverable**. Open the latest reviewed commit and copy its full SHA for your release packet. A collaborator must pull that branch and update their local catalogue snapshot to see shared games/stock; separate localhost databases do not synchronize automatically.
5. Record actual owners and human reviewers in the project board/manifest. Confirm teacher access. Do not claim an unperformed review.
6. Follow the actual LEA deliverable instructions and save its submission receipt. Pushing GitHub does not submit LEA.

Remaining agreed-scope work: full security/ownership and integrity QA; arbitrary-location weather coordinates; concurrency protections; remaining planned domain APIs; human review and submission. The course guide places completion and hardening in Build 3, but your agreed task plan controls the allocation.

## Compact evidence sheet

| Requirement | Evidence to capture | Actual result |
|---|---|---|
| B2-01 | Existing GET 200, missing GET 404, populated list 200; same DB values | Fill during your run |
| B2-02 | Website POST 201, PUT 200, PATCH 200, DELETE 204, then GET 404 | Fill during your run |
| B2-03 | Filters, ascending sort, next link, empty data 200, invalid limit 400 | Fill during your run |
| B2-04 | Validation 422, request ID/log match, anonymous 401, wrong CSRF 403 | Fill during your run |
| B2-05 | JSON/XML/YAML same values; input formats; unsupported Accept 406; aligned OpenAPI | Fill during your run; record expected and actual results |
| B2-06 | Booking composite 200; valid local/external sources; saved forced-failure evidence | Fill during your run; distinguish saved/live checks |
| B2-07 | Reviewed commit SHA, owners/reviewers, teacher access, LEA receipt | Fill after actual review/submission |

## Current format checks

JSON, XML and YAML are now supported for versioned resource responses and game/location mutation bodies. See REPRESENTATIONS.md for the exact matrix and XML structure. Send Accept: application/yaml on a game GET and expect 200. Use Accept: text/csv for the unsupported-format 406 check. Send Content-Type: text/plain for the unsupported-body 415 check. On a disposable game, PATCH stock using each of the three documented bodies and verify the stored value after each request. Quoted stock is a validation error, not an automatic conversion.

The PHP command-line consumer bin/php-consumer.php reads the same outing composite as the booking JavaScript. It does not create a reservation or alter the database. Choose tomorrow's date at demonstration time.
