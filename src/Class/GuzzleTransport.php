<?php

declare(strict_types=1);

namespace Wexample\PhpApi\Class;

use GuzzleHttp\ClientInterface;
use GuzzleHttp\RequestOptions;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Wexample\PhpApi\Common\ClientOptions;
use Wexample\PhpApi\Interface\TransportInterface;

/**
 * Sends through Guzzle, told the options' timeouts with each request: what a
 * Client sends through outside a framework bringing an HTTP client of its own.
 * Needs guzzlehttp/guzzle, which this package only suggests.
 */
final readonly class GuzzleTransport implements TransportInterface
{
    public function __construct(
        private ClientInterface $client,
    ) {
    }

    public function send(
        RequestInterface $request,
        ClientOptions $options
    ): ResponseInterface {
        // An error status is an answer: the Client reads it.
        $guzzleOptions = [RequestOptions::HTTP_ERRORS => false];

        if ($options->timeout > 0) {
            $guzzleOptions[RequestOptions::TIMEOUT] = $options->timeout;
        }

        if ($options->connectTimeout > 0) {
            $guzzleOptions[RequestOptions::CONNECT_TIMEOUT] = $options->connectTimeout;
        }

        return $this->client->send($request, $guzzleOptions);
    }
}
