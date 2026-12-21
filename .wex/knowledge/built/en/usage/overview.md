`wexample/php-api` is a generic PHP client for any JSON API: a `Client` that builds each request (PSR-7) from a path and a few options, prefixes a base URL, sends an optional `Authorization: Bearer` header, and turns any response with a status of 400 or more — or a request that never got one — into an `ApiException` that says whether retrying may help (`isTransient()`). src/Common/ClientOptions.php adds the transport policy shared with the Python `wexample_api` gateway and the TypeScript `@wexample/js-api` client: timeouts, retries of idempotent requests, a minimum delay between requests, and `checkConnection()` for health checks.

It knows nothing about the remote's payloads. Clients of APIs served by `wexample/symfony-api` — envelope `{type, code, data}`, entity schemas, repositories — build on `wexample/php-api-entity`, which extends this package; a client for a third-party service (Rocket.Chat, Stripe, …) extends src/Common/AbstractApiClient.php directly.

```php
$client = new Client(
    'https://api.example.com',
    'api-key',
    options: new ClientOptions(timeout: 30, retries: 2, rateLimitDelay: 0.5),
);

$client->checkConnection();                       // bool, never throws
$response = $client->get('v1/things', ['query' => ['page' => 1]]);

// The same client for one attempt within ten seconds: what a health check asks with.
$once = $client->withOptions($client->getOptions()->forSingleAttempt(10));
```

### What a request is described by

The options of a request are the package's own — src/Helper/RequestHelper.php —, whatever HTTP client sends it. Any other option is refused: nothing would read it.

| Option | What it says |
|---|---|
| `headers` | Headers of this request, over the client's own. |
| `query` | The query of the address — an array, or the string as it is sent —, replacing any the path carries. |
| `json` | A value sent as a JSON body. |
| `form_params` | Fields sent as a form. |
| `multipart` | Parts sent as `multipart/form-data`: each a `name` and its `contents`, a `filename` and `headers` when it has some. |
| `body` | The body as it is sent: a string, an open resource or a stream. |
| `timeout`, `connect_timeout` | Seconds this request may take, over the client's options. |

`json`, `form_params`, `multipart` and `body` each say what is sent: a request takes one.

### What the requests are sent through

The third argument of a client is what sends its requests:

- **nothing**: Guzzle, when `guzzlehttp/guzzle` is installed — the package suggests it and no longer requires it. It is looked for when the first request is sent: building a client asks for no HTTP library;
- **any PSR-18 client**: sent through as it is. PSR-18 has no word for how long an answer may take, so the timeouts of `ClientOptions` are then whatever that client was built with — Guzzle excepted, which is told them with each request;
- **a transport** (src/Interface/TransportInterface.php): handed the options along with each request. In a Symfony app, `wexample/symfony-remote` gives its configured clients one sending through the app's HttpClient.

```php
new Client('https://api.example.com', 'api-key', $anyPsr18Client);
```

Retries and the delay between requests are the client's own, whatever sends.

### In tests

src/Class/MockTransport.php answers from a queue instead of the network and keeps what it was asked:

```php
$transport = new MockTransport([new Response(200, [], '{"things": []}')]);
$client = new ThingsClient('https://api.example.com', 'api-key', $transport);

$client->getThings();

$transport->getLastRequest()->getUri();   // PSR-7: what was asked
$transport->getOptions()[0]->timeout;     // the options it came with
```
