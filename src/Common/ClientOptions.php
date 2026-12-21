<?php

declare(strict_types=1);

namespace Wexample\PhpApi\Common;

/**
 * Transport behaviour of a Client, mirroring the fields of the Python
 * wexample_api AbstractGateway. Defaults keep the historical behaviour: no
 * timeout, no retry, no pacing.
 */
final readonly class ClientOptions
{
    /**
     * @param float $timeout Seconds a whole request may take; 0 waits indefinitely.
     * @param float $connectTimeout Seconds to establish the connection; 0 waits indefinitely.
     * @param int $retries Extra attempts after a transient failure, for idempotent methods only:
     *        a retried POST or PATCH could apply twice on the remote.
     * @param float $retryDelay Seconds before the first retry, doubled at each further attempt.
     * @param float $rateLimitDelay Minimum seconds between two requests of the same client.
     */
    public function __construct(
        public float $timeout = 0.0,
        public float $connectTimeout = 0.0,
        public int $retries = 0,
        public float $retryDelay = 1.0,
        public float $rateLimitDelay = 0.0,
    ) {
    }

    /**
     * The same options with the timeouts one request asks for, each kept when
     * the request says nothing of it.
     */
    public function withTimeouts(?float $timeout, ?float $connectTimeout): self
    {
        if ($timeout === null && $connectTimeout === null) {
            return $this;
        }

        return new self(
            $timeout ?? $this->timeout,
            $connectTimeout ?? $this->connectTimeout,
            $this->retries,
            $this->retryDelay,
            $this->rateLimitDelay,
        );
    }

    /**
     * The same options for one attempt answering within $timeout: what a health
     * check asks with, a status page never waiting on a remote that retries.
     * A shorter timeout of its own is kept.
     */
    public function forSingleAttempt(float $timeout): self
    {
        return new self(
            $this->timeout > 0 ? min($this->timeout, $timeout) : $timeout,
            $this->connectTimeout > 0 ? min($this->connectTimeout, $timeout) : $timeout,
            0,
            $this->retryDelay,
            $this->rateLimitDelay,
        );
    }
}
