`wexample/php-api` is a generic PHP client for any JSON API: a Guzzle-backed `Client` that prefixes a base URL, sends an optional `Authorization: Bearer` header, and turns any response with a status of 400 or more — or a request that never got one — into an `ApiException` that says whether retrying may help (`isTransient()`). src/Common/ClientOptions.php adds the transport policy shared with the Python `wexample_api` gateway and the TypeScript `@wexample/js-api` client: timeouts, retries of idempotent requests, a minimum delay between requests, and `checkConnection()` for health checks.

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
