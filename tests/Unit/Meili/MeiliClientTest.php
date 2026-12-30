<?php

declare(strict_types=1);

namespace foun10\EasySearch\Tests\Unit\Meili;

use foun10\EasySearch\Meili\MeiliException;
use foun10\EasySearch\Tests\Unit\Double\TestableMeiliClient;
use PHPUnit\Framework\TestCase;

/**
 * What happens when a connection fails: a rebuild tries again, a customer does
 * not wait, and a write that may have arrived is never sent twice.
 */
class MeiliClientTest extends TestCase
{
    private TestableMeiliClient $client;

    protected function setUp(): void
    {
        $this->client = new TestableMeiliClient();
    }

    public function testAFailedReadIsRepeated(): void
    {
        $this->client->fails(true);
        $this->client->fails(false);
        $this->client->answers(['status' => 'ok']);

        $this->assertSame(['status' => 'ok'], $this->client->get('/x'));
        $this->assertCount(3, $this->client->attempts);
        $this->assertSame([2000000, 2000000], $this->client->pauses);
    }

    public function testAWriteWithoutAConnectionIsRepeated(): void
    {
        $this->client->fails(false);
        $this->client->answers(['taskUid' => 1]);

        $this->assertSame(['taskUid' => 1], $this->client->post('/swap-indexes', []));
    }

    /**
     * The server may have received it. Swapping twice would undo the swap.
     */
    public function testAWriteThatWasSentIsNotRepeated(): void
    {
        $this->client->fails(true);
        $this->client->answers(['taskUid' => 1]);

        try {
            $this->client->post('/swap-indexes', []);
            $this->fail('repeated a write');
        } catch (MeiliException $exception) {
            $this->assertSame('connection_failed', $exception->getErrorCode());
            $this->assertStringContainsString('timed out', $exception->getMessage());
        }

        $this->assertCount(1, $this->client->attempts);
    }

    public function testItGivesUpAfterTheLastAttempt(): void
    {
        $this->client->maxAttempts = 3;

        for ($i = 0; $i < 4; $i++) {
            $this->client->fails(false);
        }

        try {
            $this->client->get('/x');
            $this->fail('never gave up');
        } catch (MeiliException $exception) {
            $this->assertCount(3, $this->client->attempts);
            $this->assertCount(2, $this->client->pauses, 'no pause after the last one');
        }
    }

    /**
     * @dataProvider visitorProvider
     */
    public function testWhatAVisitorWaitsForIsTriedOnce(callable $call): void
    {
        $this->client->fails(false);
        $this->client->answers([]);

        try {
            $call($this->client);
            $this->fail('repeated');
        } catch (MeiliException $exception) {
            $this->assertCount(1, $this->client->attempts);
            $this->assertTrue($this->client->attempts[0]['isVisitorWaiting']);
        }
    }

    /**
     * @return array<string, array{callable}>
     */
    public function visitorProvider(): array
    {
        return [
            'search' => [static fn (TestableMeiliClient $client): array => $client->search('/indexes/a/search', [])],
            'probe' => [static fn (TestableMeiliClient $client): array => $client->probe('/indexes/a/stats')],
        ];
    }

    public function testAnAnswerIsNeverRepeatedEvenIfItIsAnError(): void
    {
        $this->client->answers(['message' => 'no such index', 'code' => 'index_not_found'], 404);

        try {
            $this->client->get('/x');
            $this->fail('no exception');
        } catch (MeiliException $exception) {
            $this->assertTrue($exception->isNotFound());
            $this->assertCount(1, $this->client->attempts);
        }
    }

    public function testAnUnreachableServerIsReportedAsSuch(): void
    {
        $this->client->fails(false);
        $this->assertFalse($this->client->isReachable());

        $this->client->answers(['status' => 'available']);
        $this->assertTrue($this->client->isReachable());
    }

    public function testATaskIsPolledUntilItIsDone(): void
    {
        $this->client->answers(['status' => 'processing']);
        $this->client->answers(['status' => 'succeeded', 'uid' => 5]);

        $this->assertSame(5, $this->client->waitForTask(5)['uid']);
        $this->assertSame([50000], $this->client->pauses);
    }

    public function testAFailedTaskIsAnError(): void
    {
        $this->client->answers(['status' => 'failed', 'error' => ['message' => 'broken', 'code' => 'x']]);

        $this->expectException(MeiliException::class);
        $this->expectExceptionMessage('broken');

        $this->client->waitForTask(5);
    }
}
