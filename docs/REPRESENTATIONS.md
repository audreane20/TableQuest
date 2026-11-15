# Build 2 representations

The same versioned resources return JSON, typed XML or YAML. Send `Accept: application/json`, `application/xml` or `application/yaml`. An absent Accept header defaults to JSON. Quality weights and wildcards are supported; unsupported responses return 406. Responses include `Vary: Accept` and `X-Request-ID`. DELETE success is 204 with no body in every format.

| Route group | Output | Input |
|---|---|---|
| Games and locations GET collections and items | JSON XML YAML | No request body |
| Games editor and client session GET | JSON XML YAML | No request body |
| Games and locations POST PUT PATCH | JSON XML YAML | JSON XML YAML |
| Outing GET | JSON XML YAML | Query parameters |
| Game image POST | JSON XML YAML | multipart form data |
| Games and locations DELETE | No success body | No request body |

POST, PUT and PATCH use Content-Type independently from Accept. Canonical media types are application/json, application/xml and application/yaml. Charset parameters are accepted. Other body types return 415, malformed bodies return 400, bodies over 64 KiB return 413 and invalid resource fields return 422. Administrators must supply their session cookie and X-CSRF-Token for writes regardless of format.

JSON stock example: `{"stock":7}`. YAML example:

```yaml
stock: 7
```

XML uses an explicit type attribute to preserve integers, strings, booleans, arrays, objects and null. Requests have a `request` root; responses have a `response` root. Array children use `item`.

```xml
<request type="object">
  <stock type="integer">7</stock>
</request>
```

A patio PATCH uses `<patio type="boolean">false</patio>`. A locations list inside game details uses `<locations type="array"><item type="integer">1</item></locations>`. All enclosing containers also need their type attribute. Duplicate XML fields, DTDs, entities and namespaces are rejected. YAML maps become objects; aliases and custom object tags are rejected. Keep YAML text quoted when a value should remain a string.

Game price is CAD cents, from 0 through 10000000. Stock is from 0 through 100000. These limits also apply to the complete website editor. Fields are validated after decoding, so a quoted stock value is invalid in any format.

Unversioned website endpoints keep their existing contracts. The future resource APIs listed in openapi-planned.yaml remain Build 3 work; they do not inherit implemented support just by appearing in that file.

Implementation: ApiPolicy negotiates and encodes output. Representation decodes bounded request bodies. CatalogApiController validates fields and calls the models. Symfony YAML handles YAML syntax without enabling PHP object deserialization. Reference: https://symfony.com/doc/7.4/components/yaml.html

## Build 3 additions

Member session GET, own reservation/order collections and item GET, cart GET and location-games GET support all three outputs. Reservation POST/PUT, cart PUT, order quote POST and order confirmation POST support all nine independent input/output pairs. Reservation DELETE returns bodyless 204; cancelled rows remain readable in owned history. The member session endpoint is `/api/v1/session`; existing administrator `/client-session` is retained. Order confirmation accepts only a quote token from the same session, with idempotent retries. See the implemented OpenAPI schemas and BUILD3-QA.md for the actual test boundaries.

XML now retains empty object/array distinctions; OPTIONS preflight and 204/304 responses skip representation serialization. Unacceptable Accept produces a safe JSON 406 fallback. Request logs redact versioned API path identifiers; no-store prevents caching session/member responses. Generated Postman requests are examples, not executed evidence.

HEAD on versioned GET routes retains GET authorization, status and negotiated headers with no body, including errors; member HEAD does not require CSRF. Member reservation dates require exact `YYYY-MM-DD` calendar values before PHP date parsing: malformed query dates (including NULs) return 400, and invalid body dates return 422. Invalid XML syntax remains 400, independently of field validation. The saved member reports include an actual parsed, redacted `safeLogSample` matched to its response request ID.
