# Where the code is

The project lives in `E:\eCommerce\Wampoon\htdocs\TableQuest` on the USB. Most changes belong in one of these folders:

| Folder | What belongs here |
|---|---|
| `public/` | The website entry point and browser assets |
| `src/Controller/` | Receive requests, validate request details and choose a response |
| `src/Model/` | Database queries and application rules |
| `src/Service/` | Weather, image handling, email and other supporting work |
| `src/Middleware/` | Rules shared by API requests |
| `src/translations/` | English and French interface text |
| `templates/` | Twig pages; shared game cards are in `templates/partials/` |
| `client/` | Earlier API demonstration client, retained for the course work |
| `db/` | Fresh database schemas and the shared catalogue snapshot |
| `bin/` | Setup, export and explicit database migration scripts |
| `tests/` | Automated checks, mostly using disposable data |
| `docs/` | Build instructions, API contracts, test evidence and setup notes |

`vendor/` contains libraries supplied by Composer. `var/` contains runtime data and backups. Keep private configuration in `config.local.php`; `config.example.php` is the shareable example.

## MVC responsibilities

- **Controller:** decide what happens for a request, check access and request input, call a model, then render a Twig view or return an API response.
- **Model:** read and write the database tables and enforce data rules. Controllers do not contain SQL queries.
- **View:** the Twig files in `templates/` display the data supplied by the controller. Browser scripts send API requests for interactive controls.

The folder is called `templates`, but those Twig files are the MVC views. Setup scripts, database connection code, middleware and external weather/email helpers support the application; they are not extra page layers.

`GameModel` replaces `GameRepository`; `GenreModel` replaces `GenreCodes`; `CatalogApiController` replaces `Lab7ApiController`. Routes keep the same public URLs. `AdminModel` still supplies the admin dashboard's cross-table reports and reservation operations; game saving delegates to `GameModel`.

## Follow one game update

1. `public/index.php` matches the URL to its controller.
2. `templates/admin-games.html.twig` displays the list. `templates/admin-edit.html.twig` displays the editor.
3. `public/assets/admin-games.js` sends the create, update, stock or remove request.
4. `src/Controller/CatalogApiController.php` handles those API requests. It handles HTTP validation, chooses the model operation and returns the response.
5. `src/Model/GameModel.php` checks game data and runs the game queries. `GenreModel.php` handles categories and `LocationModel.php` handles locations.
6. The controller returns a response, and the JavaScript updates the page or displays an error.

`GameApiController.php` contains the original basic game reads. `ApiPolicy.php` applies shared API formatting, errors and logging. Prices are stored as integer cents: 2500 means CAD 25.00.

## Follow the booking forecast

The booking template and `public/assets/app.js` request `/api/v1/outing`. `OutingController.php` combines a database location with the forecast from `src/Service/Weather.php`. If the provider fails, the location remains available and the response explains that weather is missing.

## Common edits

- Change a page layout: open its file in `templates/`.
- Change page behaviour: open its script in `public/assets/`.
- Change interface wording: update both translation files.
- Change game storage: review `GameModel.php`, `GameSchema.php`, the database schemas and relevant tests together.
- Change an API response: update the controller, `docs/openapi.yaml`, the matching root contract and Postman examples.
- Share current games and stock: follow `docs/CATALOG-SHARING.md`. Git does not synchronize two running local databases.
