# API request and response formats

Use `Accept` to choose the response format and `Content-Type` to tell the API what you sent. For example, you can send a stock change in XML and get the updated game back in JSON. If you leave out `Accept`, the API returns JSON. It also understands wildcards and preference weights. Responses include `Vary: Accept` and `X-Request-ID`.

| Route group | Output | Input |
|---|---|---|
| Games and locations GET collections and items | JSON XML YAML | No request body |
| Games editor and client session GET | JSON XML YAML | No request body |
| Games and locations POST PUT PATCH | JSON XML YAML | JSON XML YAML |
| Outing GET | JSON XML YAML | Query parameters |
| Game image POST | JSON XML YAML | multipart form data |
| Games and locations DELETE | No success body | No request body |

For a catalogue edit, send your admin session cookie and `X-CSRF-Token`. The supported formats are `application/json`, `application/xml` and `application/yaml`. You can include a charset.

| Status | What to check |
| --- | --- |
| 400 | The API couldn’t parse the request. Check the syntax. |
| 406 | The requested response format isn’t available. The error comes back as JSON. |
| 413 | The body exceeds 64 KiB. |
| 415 | The request uses an unsupported content type. |
| 422 | The API could read the body, but a field failed validation. |

## Set stock to seven

In JSON, send `{"stock":7}`. In YAML, use the following field.

```yaml
stock: 7
```

In XML, the `type` attribute tells us whether a value is an integer, string, boolean, array, object or null. Use `request` for the outer tag when sending data. The API replies with `response` and uses `item` for each entry in an array.

```xml
<request type="object">
  <stock type="integer">7</stock>
</request>
```

A patio PATCH uses `<patio type="boolean">false</patio>`. A locations list inside game details uses `<locations type="array"><item type="integer">1</item></locations>`. All enclosing containers also need their type attribute. Duplicate XML fields, DTDs, entities and namespaces are rejected. YAML maps become objects; aliases and custom object tags are rejected. Keep YAML text quoted when a value should remain a string.

We store prices in Canadian cents. The shop editor and API accept prices from 0 to 10,000,000 cents and stock from 0 to 100,000. The stock value must be an integer. For example, `"7"` is a string and fails validation.

## Where the checks happen

`Representation` reads the request body, `CatalogApiController` checks the fields and calls the models, and `ApiPolicy` formats the reply. We use [Symfony YAML](https://symfony.com/doc/7.4/components/yaml.html) with PHP object deserialization disabled. The [OpenAPI file](openapi.yaml) lists the versioned endpoints. Website routes outside the API keep their own formats.

## Customer requests in Build 3

- Use `/api/v1/session` for customers and `/api/v1/client-session` for the admin client. Session details, orders, reservations, the cart and games at a café can come back in all three formats.
- Creating or editing reservations, replacing a cart, requesting a quote and confirming an order support all nine input and output combinations. Confirm with the quote token from the same session. Sending the same token again returns the same order.
- Cancelling a booking returns 204 with an empty body. The customer can still see the cancellation in their history.
- Dates must be real calendar dates in `YYYY-MM-DD` format. A malformed query date, including a null byte, returns 400. A bad date in a valid body returns 422. Broken XML returns 400.

HEAD uses the same permissions, status and response headers as GET, even for errors. It sends no body and needs no CSRF token. OPTIONS preflight, 204 and 304 also skip body formatting. XML keeps empty objects separate from empty lists.

We set `no-store` on session and member responses and remove record IDs from logged paths. The saved reports include a `safeLogSample` with the same request ID as the response. See [D4 QA evidence](D4-EVIDENCE.md) for the checks we ran. Postman examples are listed separately.
