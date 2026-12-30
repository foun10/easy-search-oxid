<?php

declare(strict_types=1);

namespace foun10\EasySearch\Tests\Unit\Double;

use foun10\EasySearch\Meili\MeiliClient;

/**
 * MeiliClient without a network: every attempt takes the next scripted
 * response, and a pause is recorded instead of slept.
 */
class TestableMeiliClient extends MeiliClient
{
    /** @var array<int, array{body: ?string, status: int, error: string, connected: bool}> */
    public array $responses = [];

    /** @var array<int, array{method: string, url: string, isVisitorWaiting: bool}> */
    public array $attempts = [];

    /** @var int[] Microseconds */
    public array $pauses = [];

    public int $maxAttempts = 5;

    public function __construct()
    {
        parent::__construct(new class () extends TestableMeiliConfiguration {
            public function getHost(): string
            {
                return 'http://meilisearch.test';
            }
        });
    }

    public function answers(array $body, int $status = 200): void
    {
        $this->responses[] = [
            'body' => (string) json_encode($body), 'status' => $status, 'error' => '', 'connected' => true,
        ];
    }

    public function fails(bool $connected): void
    {
        $this->responses[] = ['body' => null, 'status' => 0, 'error' => 'timed out', 'connected' => $connected];
    }

    protected function send(string $method, string $url, ?array $payload, bool $isVisitorWaiting): array
    {
        $this->attempts[] = ['method' => $method, 'url' => $url, 'isVisitorWaiting' => $isVisitorWaiting];

        return array_shift($this->responses);
    }

    protected function getMaxAttempts(): int
    {
        return $this->maxAttempts;
    }

    protected function pause(int $microseconds): void
    {
        $this->pauses[] = $microseconds;
    }
}
