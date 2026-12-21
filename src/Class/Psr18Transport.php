<?php

declare(strict_types=1);

namespace Wexample\PhpApi\Class;

use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Wexample\PhpApi\Common\ClientOptions;
use Wexample\PhpApi\Interface\TransportInterface;

/**
 * Sends through any PSR-18 client, as it is: the time an answer may take is
 * what that client was built with — the options' timeouts have no way in.
 */
final readonly class Psr18Transport implements TransportInterface
{
    public function __construct(
        private ClientInterface $client,
    ) {
    }

    public function send(
        RequestInterface $request,
        ClientOptions $options
    ): ResponseInterface {
        return $this->client->sendRequest($request);
    }
}
