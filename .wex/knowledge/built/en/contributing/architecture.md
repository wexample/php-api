## Architecture

Two client classes, one options object, one exception, and what a request is sent through. Everything lives under `Wexample\PhpApi\` (PSR-4 on `src/`, declared in composer.json): `Common/` holds the classes an application builds on, `Enum/` the HTTP method, `Exceptions/` the error, `Interface/`, `Class/` and `Helper/` the transport. The runtime dependencies are the PSR interfaces (`psr/http-client`, `psr/http-message`) and `guzzlehttp/psr7`, the PSR-7 messages a request is built with — not an HTTP client: `guzzlehttp/guzzle` is suggested and probed with `class_exists()`, as Symfony's `VarDumper` is.

The entity layer that used to live here — repositories, schemas, the `{type, code, data}` envelope — moved to `wexample/php-api-entity`, whose `AbstractApiEntitiesClient` extends `AbstractApiClient`. Nothing in this package knows the shape of a response body.

### The path of a request

`$client->get('things')` goes through src/Common/Client.php:

1. `request()` normalizes the method with `HttpMethod::toValue()`, so both the enum and a raw string (`'delete'`, `'PROPFIND'`) are accepted.
2. `send()` merges the headers — `User-Agent` from `static::USER_AGENT` and `Accept: application/json`, under the client's default headers, under the per-call ones — and has src/Helper/RequestHelper.php build the PSR-7 request: the path resolved against the base URL as a link is against its page, the `query`, and the one option saying what is sent. A `json` or a form body says its `Content-Type` unless the headers already do; a `multipart` body replaces any, its boundary being its own. An option no request is described by is refused there, rather than silently dropped.
3. It then waits for the rate limit (`waitForRateLimit()`: the gap since the previous request is topped up to `rateLimitDelay`) and hands the request to the transport, with the options — the timeouts of the call over the client's. Any status `>= 400` becomes `ApiException::fromResponse()`; what the transport raises (PSR-18's `ClientExceptionInterface`: connection refused, DNS, timeout) becomes `ApiException::fromTransportFailure()`.
4. Back in `request()`, a transient `ApiException` is retried up to `retries` times, waiting `retryDelay` seconds doubled at each attempt — only for idempotent methods (`HttpMethod::isIdempotent()`: everything but POST and PATCH), since a retried POST could apply twice on the remote. A method outside the enum is never retried.

Every wait goes through the protected `pause()`, which tests override to record delays instead of sleeping.

### Options

src/Common/ClientOptions.php is a readonly value object passed as the constructor's last argument. Its fields mirror the Python `AbstractGateway` (`timeout`, `rate_limit_delay`, `retries`) and `@wexample/js-api`'s `ApiClientOptions`; every duration is in seconds. Defaults keep the historical behaviour — no timeout, no retry, no pacing — so existing clients are unchanged until they opt in. Retries and pacing are enforced in `Client`, above whatever sends; the timeouts are handed to the transport with each request.

`checkConnection()` requests `static::PING_PATH` (empty by default: the base URL) and answers a boolean; a subclass points it at the remote's health route.

`withOptions()` gives the same client asking with other options, this one left as it is; `ClientOptions::forSingleAttempt($timeout)` gives the options of one attempt answering within a time, a shorter timeout of its own kept. Together they are what a health check asks with: php-remote's `ApiClientRemote` checks once, whatever retries the client is allowed.

`ApiException::isTransientStatus()` holds the one list of the statuses saying "later" — every 5xx, and 408, 425, 429 —, public so that a transport not built on this client asks the same question: symfony-remote's remotes on Symfony's HttpClient retry by it.

### The transport

PSR-18 says how a request is sent — `sendRequest(RequestInterface): ResponseInterface` — and nothing of how long its answer may take, which a health check must bound per call (`forSingleAttempt()`). So the client does not hold a PSR-18 client but a src/Interface/TransportInterface.php: `send(RequestInterface, ClientOptions)`, an answer returned whatever its status, redirects followed, PSR-18's exception raised when none came. src/Helper/TransportHelper.php makes one of what the constructor was handed:

- a transport is kept as it is;
- a Guzzle client becomes a src/Class/GuzzleTransport.php, which sends with `timeout`, `connect_timeout` and `http_errors: false` — the only class naming Guzzle's client;
- any other PSR-18 client becomes a src/Class/Psr18Transport.php: sent through as it is, the timeouts being that client's own;
- nothing becomes a `GuzzleTransport` on a new Guzzle client when Guzzle is installed, and a `LogicException` saying what to hand over otherwise — at the first request, not in the constructor: a client handed nothing is built wherever the package is installed.

A transport wraps another to add what every request of a client goes through: php-remote's rate limiter and call reporter are two such wrappers, symfony-remote's `HttpClientTransport` sends through Symfony's HttpClient. src/Class/MockTransport.php is the one for tests, shipped in `src/` so that every package building a client on this one tests it without an HTTP client.

Options that were Guzzle's and are no longer read — `sink`, `stream`, `auth`, `verify`, `allow_redirects`… — are refused by `RequestHelper`. What they configured belongs to the HTTP client handed over.

### JSON and debugging

`Client::requestJson()` decodes the body with `JSON_THROW_ON_ERROR` and requires an array; both failures become `ApiException`. src/Common/AbstractApiClient.php makes it public and adds two concerns:

- a debug trap: with `setDebugEnabled(true)`, an exception outside the 4xx range is dumped — endpoint, payload, decoded response and a ready-to-paste `curl -i -X …` line — through `VarDumper` when present, as JSON otherwise, then rethrown;
- `requestFormDataFromJson()`, the upload convention shared with `@wexample/js-api`: a multipart part named `data` holding the JSON payload, then the files as `upload_0`, `upload_1`, … each given as a path, an `SplFileInfo`, an open resource or a raw multipart part.

### Errors

src/Exceptions/ApiException.php is the only exception. Its code is the HTTP status (0 when no response came back); `getResponseBody()` and `getResponseData()` expose the raw and decoded body. `isTransient()` is the retry contract used by `Client` and by callers such as `symfony-data-sync`: true for a transport failure, any 5xx, 408, 425 and 429; false for other 4xx and for an unreadable response.

### HTTP methods

src/Enum/HttpMethod.php is the backed enum every method accepts. src/Const/HttpMethod.php, the former class of string constants, is kept for callers not yet migrated and marked `@deprecated`: its values are plain strings, which every method still accepts.
