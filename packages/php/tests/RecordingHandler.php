<?php

declare(strict_types=1);

namespace KrestonBulmar\FakturiraneBg\Tests;

use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\Promise\PromiseInterface;
use Psr\Http\Message\RequestInterface;

/**
 * A Guzzle handler that answers from a queue and records every request it receives.
 */
final class RecordingHandler
{
    /** @var list<RequestInterface> */
    public array $requests = [];

    /** @var list<array<string, mixed>> */
    public array $options = [];

    private MockHandler $mock;

    /**
     * @param list<mixed> $queue responses or exceptions
     */
    public function __construct(array $queue)
    {
        $this->mock = new MockHandler($queue);
    }

    /**
     * @param array<string, mixed> $options
     */
    public function __invoke(RequestInterface $request, array $options): PromiseInterface
    {
        $this->requests[] = $request;
        $this->options[] = $options;

        return ($this->mock)($request, $options);
    }

    /**
     * @return array<mixed>
     */
    public function jsonBody(int $index): array
    {
        $decoded = json_decode((string) $this->requests[$index]->getBody(), true);

        return is_array($decoded) ? $decoded : [];
    }
}
