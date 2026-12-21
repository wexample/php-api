<?php

declare(strict_types=1);

namespace Wexample\PhpApi\Tests\Unit;

use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Client\NetworkExceptionInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use RuntimeException;
use Wexample\PhpApi\Class\GuzzleTransport;
use Wexample\PhpApi\Class\MockTransport;
use Wexample\PhpApi\Class\Psr18Transport;
use Wexample\PhpApi\Common\ClientOptions;
use Wexample\PhpApi\Exceptions\ApiException;
use Wexample\PhpApi\Helper\TransportHelper;
use Wexample\PhpApi\Tests\Fixtures\PausingClient;

/**
 * A client and what it sends through: a transport handed the options with
 * each request, or a PSR-18 client sent through as it is.
 */
class TransportTest extends TestCase
{
    public function testATransportIsHandedTheRequestAndTheOptionsItCameWith(): void
    {
        $transport = new MockTransport([new Response(200), new Response(200), new Response(200)]);
        $client = new PausingClient('https://remote.test/api', 'secret', $transport, options: new ClientOptions(timeout: 30, connectTimeout: 5, retries: 2));

        $client->post('things', ['json' => ['name' => 'a'], 'query' => ['dry' => 1]]);

        $request = $transport->getLastRequest();
        $this->assertSame('POST', $request->getMethod());
        $this->assertSame('https://remote.test/api/things?dry=1', (string) $request->getUri());
        $this->assertSame('Bearer secret', $request->getHeaderLine('Authorization'));
        $this->assertSame('{"name":"a"}', (string) $request->getBody());
        $this->assertSame([30.0, 5.0], [$transport->getOptions()[0]->timeout, $transport->getOptions()[0]->connectTimeout]);

        // What one request asks for, over the client's own.
        $client->get('things', ['timeout' => 120]);
        $this->assertSame([120.0, 5.0], [$transport->getOptions()[1]->timeout, $transport->getOptions()[1]->connectTimeout]);

        // What a check asks with, the client left as it is.
        $client->withOptions($client->getOptions()->forSingleAttempt(10))->get('health');
        $this->assertSame([10.0, 5.0, 0], [$transport->getOptions()[2]->timeout, $transport->getOptions()[2]->connectTimeout, $transport->getOptions()[2]->retries]);
        $this->assertSame(0, $transport->countAnswers());
    }

    public function testAnyPsr18ClientIsSentThroughAsItIs(): void
    {
        $psr18 = new class () implements ClientInterface {
            /** @var list<RequestInterface> */
            public array $requests = [];

            public function sendRequest(RequestInterface $request): ResponseInterface
            {
                $this->requests[] = $request;

                return new Response(404, [], '{"error":"missing"}');
            }
        };

        $this->assertInstanceOf(Psr18Transport::class, TransportHelper::create($psr18));

        try {
            (new PausingClient('https://remote.test', httpClient: $psr18, options: new ClientOptions(timeout: 30)))->get('things');
            $this->fail('An error status is raised, whatever the client answering it.');
        } catch (ApiException $exception) {
            $this->assertSame(404, $exception->getCode());
            $this->assertSame(['error' => 'missing'], $exception->getResponseData());
        }

        $this->assertSame('https://remote.test/things', (string) $psr18->requests[0]->getUri());
    }

    public function testWhatAPsr18ClientFailsOnIsTriedAgainLikeAnyTransportFailure(): void
    {
        $failure = new class ('Connection refused') extends RuntimeException implements NetworkExceptionInterface {
            public function getRequest(): RequestInterface
            {
                throw new RuntimeException('Not asked here.');
            }
        };
        $transport = new MockTransport([$failure, new Response(200)]);
        $client = new PausingClient('https://remote.test', httpClient: $transport, options: new ClientOptions(retries: 1, retryDelay: 0.5));

        $this->assertSame(200, $client->get('things')->getStatusCode());
        $this->assertCount(2, $transport->getRequests());
        $this->assertSame([0.5], $client->pauses);
    }

    public function testATransportIsKeptAndGuzzleIsWhatNothingHandedSendsThrough(): void
    {
        $transport = new MockTransport();

        $this->assertSame($transport, TransportHelper::create($transport));
        $this->assertInstanceOf(GuzzleTransport::class, TransportHelper::create());
    }
}
