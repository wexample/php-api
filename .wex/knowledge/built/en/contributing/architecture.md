## Architecture

Two client classes, one options object, one exception. Everything lives under `Wexample\PhpApi\` (PSR-4 on `src/`, declared in composer.json): `Common/` holds the classes an application builds on, `Enum/` the HTTP method, `Exceptions/` the error. The only runtime dependency is `guzzlehttp/guzzle`; Symfony's `VarDumper` is probed with `class_exists()` and stays optional.

The entity layer that used to live here — repositories, schemas, the `{type, code, data}` envelope — moved to `wexample/php-api-entity`, whose `AbstractApiEntitiesClient` extends `AbstractApiClient`. Nothing in this package knows the shape of a response body.

### The path of a request

`$client->get('things')` goes through src/Common/Client.php:

1. `request()` normalizes the method with `HttpMethod::toValue()`, so both the enum and a raw string (`'delete'`, `'PROPFIND'`) are accepted.
2. `buildRequestOptions()` merges headers — `User-Agent` from `static::USER_AGENT` and `Accept: application/json`, under the client's default headers, under the per-call ones — adds `timeout` and `connect_timeout` from `ClientOptions` unless the call sets its own, and drops any `content-type` when `multipart` is set so Guzzle writes its own boundary.
3. `send()` first waits for the rate limit (`waitForRateLimit()`: the gap since the previous request is topped up to `rateLimitDelay`), then calls Guzzle. A `RequestException` carrying a response and any status `>= 400` become `ApiException::fromResponse()`; a failure with no response (connection refused, DNS, timeout) becomes `ApiException::fromTransportFailure()`.
4. Back in `request()`, a transient `ApiException` is retried up to `retries` times, waiting `retryDelay` seconds doubled at each attempt — only for idempotent methods (`HttpMethod::isIdempotent()`: everything but POST and PATCH), since a retried POST could apply twice on the remote. A method outside the enum is never retried.

Every wait goes through the protected `pause()`, which tests override to record delays instead of sleeping.

### Options

src/Common/ClientOptions.php is a readonly value object passed as the constructor's last argument. Its fields mirror the Python `AbstractGateway` (`timeout`, `rate_limit_delay`, `retries`) and `@wexample/js-api`'s `ApiClientOptions`; every duration is in seconds. Defaults keep the historical behaviour — no timeout, no retry, no pacing — so existing clients are unchanged until they opt in. The options apply to the injected Guzzle client as well, since they are enforced in `Client` rather than in a Guzzle middleware.

`checkConnection()` requests `static::PING_PATH` (empty by default: the base URL) and answers a boolean; a subclass points it at the remote's health route.

`withOptions()` gives the same client asking with other options, this one left as it is; `ClientOptions::forSingleAttempt($timeout)` gives the options of one attempt answering within a time, a shorter timeout of its own kept. Together they are what a health check asks with: php-remote's `ApiClientRemote` checks once, whatever retries the client is allowed.

`ApiException::isTransientStatus()` holds the one list of the statuses saying "later" — every 5xx, and 408, 425, 429 —, public so that a transport not built on this client asks the same question: symfony-remote's remotes on Symfony's HttpClient retry by it.

### JSON and debugging

`Client::requestJson()` decodes the body with `JSON_THROW_ON_ERROR` and requires an array; both failures become `ApiException`. src/Common/AbstractApiClient.php makes it public and adds two concerns:

- a debug trap: with `setDebugEnabled(true)`, an exception outside the 4xx range is dumped — endpoint, payload, decoded response and a ready-to-paste `curl -i -X …` line — through `VarDumper` when present, as JSON otherwise, then rethrown;
- `requestFormDataFromJson()`, the upload convention shared with `@wexample/js-api`: a multipart part named `data` holding the JSON payload, then the files as `upload_0`, `upload_1`, … each given as a path, an `SplFileInfo`, an open resource or a raw Guzzle part.

### Errors

src/Exceptions/ApiException.php is the only exception. Its code is the HTTP status (0 when no response came back); `getResponseBody()` and `getResponseData()` expose the raw and decoded body. `isTransient()` is the retry contract used by `Client` and by callers such as `symfony-data-sync`: true for a transport failure, any 5xx, 408, 425 and 429; false for other 4xx and for an unreadable response.

### HTTP methods

src/Enum/HttpMethod.php is the backed enum every method accepts. src/Const/HttpMethod.php, the former class of string constants, is kept for callers not yet migrated and marked `@deprecated`: its values are plain strings, which every method still accepts.
