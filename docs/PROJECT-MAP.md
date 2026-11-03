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

## Follow one game update

1. `public/index.php` matches the URL to its controller.
2. `templates/admin-games.html.twig` displays the list. `templates/admin-edit.html.twig` displays the editor.
3. `public/assets/admin-games.js` sends the create, update, stock or remove request.
4. `src/Controller/Lab7ApiController.php` handles those API requests. Its name is retained from the earlier lab to avoid breaking existing references.
5. `src/Model/AdminModel.php` checks the full game details. `GameRepository.php` reads and saves the game columns and location links.
6. The controller returns a response, and the JavaScript updates the page or displays an error.

`GameApiController.php` contains the original basic game reads. `ApiPolicy.php` applies shared API formatting, errors and logging. Prices are stored as integer cents: 2500 means CAD 25.00.

## Follow the booking forecast

The booking template and `public/assets/app.js` request `/api/v1/outing`. `OutingController.php` combines a database location with the forecast from `src/Service/Weather.php`. If the provider fails, the location remains available and the response explains that weather is missing.

## Common edits

- Change a page layout: open its file in `templates/`.
- Change page behaviour: open its script in `public/assets/`.
- Change interface wording: update both translation files.
- Change game storage: review `GameRepository.php`, `GameSchema.php`, the database schemas and relevant tests together.
- Change an API response: update the controller, `docs/openapi.yaml`, the matching root contract and Postman examples.
- Share current games and stock: follow `docs/CATALOG-SHARING.md`. Git does not synchronize two running local databases.

## Readability conventions

Use four spaces in PHP and two in browser files/templates. Keep one statement per line, separate logical steps with a blank line, and use descriptive local names when a short name would be unclear. Add comments for decisions or constraints, such as why a transaction is needed. Avoid comments that simply repeat the next line.

Keep formatting changes separate from feature changes when practical. Run the relevant tests before committing. Build walkthroughs and the manifest record the actual implemented scope and assistance; editing the style does not change those records.
