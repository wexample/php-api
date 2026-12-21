<?php

declare(strict_types=1);

namespace Wexample\PhpApi\Class;

use LogicException;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Throwable;
use Wexample\PhpApi\Common\ClientOptions;
use Wexample\PhpApi\Interface\TransportInterface;

/**
 * A transport for tests: answers from a queue instead of the network, and
 * keeps what it was asked — each request, with the options it came with.
 */
final class MockTransport implements TransportInterface
{
    /** @var list<ResponseInterface|Throwable> */
    private array $answers = [];

    /** @var list<RequestInterface> */
    private array $requests = [];

    /** @var list<ClientOptions> */
    private array $options = [];

    /**
     * @param list<ResponseInterface|Throwable> $answers given in turn, a Throwable being raised
     */
    public function __construct(array $answers = [])
    {
        $this->append(...$answers);
    }

    public function append(ResponseInterface|Throwable ...$answers): void
    {
        array_push($this->answers, ...array_values($answers));
    }

    public function send(
        RequestInterface $request,
        ClientOptions $options
    ): ResponseInterface {
        $this->requests[] = $request;
        $this->options[] = $options;

        $answer = array_shift($this->answers)
            ?? throw new LogicException(sprintf('No answer left for %s %s.', $request->getMethod(), $request->getUri()));

        return $answer instanceof Throwable ? throw $answer : $answer;
    }

    /**
     * @return list<RequestInterface>
     */
    public function getRequests(): array
    {
        return $this->requests;
    }

    public function getLastRequest(): ?RequestInterface
    {
        return $this->requests === [] ? null : $this->requests[array_key_last($this->requests)];
    }

    /**
     * @return list<ClientOptions> what each request came with, in the order of getRequests()
     */
    public function getOptions(): array
    {
        return $this->options;
    }

    /** How many answers nobody asked for yet. */
    public function countAnswers(): int
    {
        return count($this->answers);
    }
}
