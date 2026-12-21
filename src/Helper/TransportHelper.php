<?php

declare(strict_types=1);

namespace Wexample\PhpApi\Helper;

use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\ClientInterface as GuzzleClientInterface;
use LogicException;
use Psr\Http\Client\ClientInterface;
use Wexample\PhpApi\Class\GuzzleTransport;
use Wexample\PhpApi\Class\Psr18Transport;
use Wexample\PhpApi\Interface\TransportInterface;

final class TransportHelper
{
    /**
     * The transport of what a Client was handed: a transport as it is, Guzzle
     * with the timeouts it understands, any other PSR-18 client as it sends —
     * and Guzzle when nothing was handed and it is installed.
     */
    public static function create(ClientInterface|TransportInterface|null $httpClient = null): TransportInterface
    {
        return match (true) {
            $httpClient instanceof TransportInterface => $httpClient,
            $httpClient instanceof GuzzleClientInterface => new GuzzleTransport($httpClient),
            $httpClient instanceof ClientInterface => new Psr18Transport($httpClient),
            class_exists(GuzzleClient::class) => new GuzzleTransport(new GuzzleClient()),
            default => throw new LogicException('No HTTP client to send through: hand the client a transport or a PSR-18 client, or install guzzlehttp/guzzle.'),
        };
    }
}
