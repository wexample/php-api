<?php

declare(strict_types=1);

namespace Wexample\PhpApi\Common;

use function array_merge;

use JsonException;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\ResponseInterface;

use function rtrim;

use Wexample\PhpApi\Enum\HttpMethod;
use Wexample\PhpApi\Exceptions\ApiException;
use Wexample\PhpApi\Helper\RequestHelper;
use Wexample\PhpApi\Helper\TransportHelper;
use Wexample\PhpApi\Interface\TransportInterface;

/**
 * Generic JSON API client, for any remote service. It builds each request
 * (PSR-7) and sends it through a transport: any PSR-18 client, Guzzle when
 * nothing else is handed, the HTTP client of the framework it runs in.
 *
 * @example
 * $client = new Client('https://api.example.com', 'api-key-here', options: new ClientOptions(timeout: 30));
 * $response = $client->get('/v1/things', ['query' => ['page' => 1]]);
 */
class Client
{
    /**
     * Sent unless a default or per-request header overrides it; subclasses
     * redefine the constant to identify themselves.
     */
    public const string USER_AGENT = 'wexample-php-api';

    /**
     * Path requested by checkConnection(), relative to the base URL.
     */
    public const string PING_PATH = '';

    private ?TransportInterface $transport;
    private string $baseUrl;
    private ClientOptions $options;
    private ?float $lastRequestAt = null;

    /**
     * @param string $baseUrl Base URL of the API, e.g. https://api.example.com.
     * @param string|null $apiKey Optional API key for Bearer authentication.
     * @param ClientInterface|TransportInterface|null $httpClient What the requests are sent through: a transport,
     *        or a PSR-18 client — sent through as it is, Guzzle being told the options' timeouts. Guzzle when null,
     *        looked for when the first request is sent: a client is built without any HTTP library at hand.
     * @param array<string, string> $defaultHeaders Extra headers sent with every request.
     */
    public function __construct(
        string $baseUrl,
        public readonly ?string $apiKey = null,
        ClientInterface|TransportInterface|null $httpClient = null,
        private array $defaultHeaders = [],
        ?ClientOptions $options = null,
    ) {
        $this->baseUrl = rtrim($baseUrl, '/') . '/';
        $this->options = $options ?? new ClientOptions();

        $this->transport = $httpClient === null ? null : TransportHelper::create($httpClient);

        if ($apiKey !== null) {
            $this->setApiKey($apiKey);
        }
    }

    public function setApiKey(string $apiKey): void
    {
        $this->setBearerToken($apiKey);
    }

    public function getBaseUrl(): string
    {
        return $this->baseUrl;
    }

    public function getOptions(): ClientOptions
    {
        return $this->options;
    }

    /**
     * The same client asking with other options — its address, key and headers
     * kept —, this one left as it is.
     */
    public function withOptions(ClientOptions $options): static
    {
        return clone($this, ['options' => $options]);
    }

    /**
     * Whether the remote answers PING_PATH without an error status. A failure
     * of any kind is the answer, not an error: callers use it for health checks.
     */
    public function checkConnection(): bool
    {
        try {
            $this->request(HttpMethod::GET, static::PING_PATH);
        } catch (ApiException) {
            return false;
        }

        return true;
    }

    /**
     * @return array<string, string>
     */
    public function getDefaultHeaders(): array
    {
        return $this->defaultHeaders;
    }

    /**
     * @param array<string, string> $headers
     */
    public function setDefaultHeaders(array $headers): void
    {
        foreach ($headers as $name => $value) {
            $this->setDefaultHeader($name, $value);
        }
    }

    public function setDefaultHeader(string $name, string $value): void
    {
        $this->defaultHeaders[$name] = $value;
    }

    public function removeDefaultHeader(string $name): void
    {
        unset($this->defaultHeaders[$name]);
    }

    public function setBearerToken(string $token): void
    {
        $this->setDefaultHeader('Authorization', 'Bearer ' . $token);
    }

    protected function requestJson(HttpMethod|string $method, string $path, array $options = []): array
    {
        $response = $this->request($method, $path, $options);

        $body = (string) $response->getBody();

        try {
            $data = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new ApiException(
                'Invalid JSON response: ' . $e->getMessage(),
                previous: $e
            );
        }

        if (! is_array($data)) {
            throw new ApiException('Unexpected JSON response shape (expected object/array).');
        }

        return $data;
    }

    /**
     * Performs a GET request on the  API.
     *
     * @param array<string, mixed> $options What the request is described by (RequestHelper::OPTIONS).
     */
    public function get(string $path, array $options = []): ResponseInterface
    {
        return $this->request(HttpMethod::GET, $path, $options);
    }

    /**
     * Performs a POST request on the  API.
     *
     * @param array<string, mixed> $options What the request is described by (RequestHelper::OPTIONS).
     */
    public function post(string $path, array $options = []): ResponseInterface
    {
        return $this->request(HttpMethod::POST, $path, $options);
    }

    /**
     * Performs a PUT request on the  API.
     *
     * @param array<string, mixed> $options What the request is described by (RequestHelper::OPTIONS).
     */
    public function put(string $path, array $options = []): ResponseInterface
    {
        return $this->request(HttpMethod::PUT, $path, $options);
    }

    /**
     * Performs a PATCH request on the  API.
     *
     * @param array<string, mixed> $options What the request is described by (RequestHelper::OPTIONS).
     */
    public function patch(string $path, array $options = []): ResponseInterface
    {
        return $this->request(HttpMethod::PATCH, $path, $options);
    }

    /**
     * Performs a DELETE request on the  API.
     *
     * @param array<string, mixed> $options What the request is described by (RequestHelper::OPTIONS).
     */
    public function delete(string $path, array $options = []): ResponseInterface
    {
        return $this->request(HttpMethod::DELETE, $path, $options);
    }

    /**
     * Sends an HTTP request using the underlying client, retrying transient
     * failures of idempotent methods as ClientOptions allows.
     *
     * @param array<string, mixed> $options What the request is described by (RequestHelper::OPTIONS).
     *
     * @throws ApiException When transport fails or the API replies with an error status.
     */
    public function request(HttpMethod|string $method, string $path, array $options = []): ResponseInterface
    {
        $method = HttpMethod::toValue($method);
        // A method outside the enum (WebDAV, custom verbs) is never assumed idempotent.
        $retries = HttpMethod::tryFrom($method)?->isIdempotent() ? $this->options->retries : 0;

        for ($attempt = 0; ; $attempt++) {
            try {
                return $this->send($method, $path, $options);
            } catch (ApiException $exception) {
                if ($attempt >= $retries || ! $exception->isTransient()) {
                    throw $exception;
                }

                $this->pause($this->options->retryDelay * (2 ** $attempt));
            }
        }
    }

    /**
     * Sleeps between attempts and to honour the rate limit; overridden by
     * tests to observe the delays without waiting.
     */
    protected function pause(float $seconds): void
    {
        usleep((int) round($seconds * 1_000_000));
    }

    private function send(string $method, string $path, array $options): ResponseInterface
    {
        // Built for each attempt: a body sent once is not read twice.
        $request = RequestHelper::create(
            $method,
            $this->baseUrl,
            $path,
            $this->buildHeaders($options[RequestHelper::OPTION_HEADERS] ?? []),
            $options
        );

        $this->waitForRateLimit();

        try {
            $response = ($this->transport ??= TransportHelper::create())->send($request, $this->options->withTimeouts(
                $options[RequestHelper::OPTION_TIMEOUT] ?? null,
                $options[RequestHelper::OPTION_CONNECT_TIMEOUT] ?? null,
            ));
        } catch (ClientExceptionInterface $exception) {
            throw ApiException::fromTransportFailure($exception);
        }

        if ($response->getStatusCode() >= 400) {
            throw ApiException::fromResponse($response);
        }

        return $response;
    }

    private function waitForRateLimit(): void
    {
        $now = microtime(true);

        if ($this->lastRequestAt !== null) {
            $wait = $this->options->rateLimitDelay - ($now - $this->lastRequestAt);

            if ($wait > 0) {
                $this->pause($wait);
                $now += $wait;
            }
        }

        $this->lastRequestAt = $now;
    }

    /**
     * @param array<string, string> $headers
     * @return array<string, string>
     */
    private function buildHeaders(array $headers): array
    {
        return array_merge(
            [
                'User-Agent' => static::USER_AGENT,
                'Accept' => 'application/json',
            ],
            $this->defaultHeaders,
            $headers,
        );
    }
}
