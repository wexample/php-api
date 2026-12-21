<?php

declare(strict_types=1);

namespace Wexample\PhpApi\Interface;

use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Wexample\PhpApi\Common\ClientOptions;

/**
 * What a Client sends its requests through: one request out, its answer back.
 *
 * PSR-18 says how a request is sent, not how long its answer may take: a
 * transport is handed the options along with the request, and tells the HTTP
 * client under it what it understands of them — the timeouts. Retries and
 * pacing are the Client's own, above any transport.
 */
interface TransportInterface
{
    /**
     * An answer is returned whatever its status; redirects are followed.
     *
     * @throws ClientExceptionInterface when no answer came: connection refused, DNS failure, timeout
     */
    public function send(
        RequestInterface $request,
        ClientOptions $options
    ): ResponseInterface;
}
