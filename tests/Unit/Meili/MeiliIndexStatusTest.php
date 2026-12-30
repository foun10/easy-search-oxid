<?php

declare(strict_types=1);

namespace foun10\EasySearch\Tests\Unit\Meili;

use foun10\EasySearch\Meili\MeiliException;
use foun10\EasySearch\Meili\MeiliIndexStatus;
use foun10\EasySearch\Tests\Unit\Double\SpyMeiliClient;
use foun10\EasySearch\Tests\Unit\Double\TestableMeiliConfiguration;
use PHPUnit\Framework\TestCase;

class MeiliIndexStatusTest extends TestCase
{
    private const INDEX = '/indexes/foun10easysearch_s1_l0';

    private SpyMeiliClient $client;

    private MeiliIndexStatus $status;

    private string $timezone;

    protected function setUp(): void
    {
        $this->timezone = date_default_timezone_get();
        date_default_timezone_set('Europe/Berlin');

        $this->client = new SpyMeiliClient();
        $this->status = new MeiliIndexStatus($this->client, new TestableMeiliConfiguration());

        $this->client->answers['GET ' . self::INDEX] = ['createdAt' => '2026-12-30T10:00:00.123456789Z'];
        $this->client->answers['GET ' . self::INDEX . '/stats'] = ['numberOfDocuments' => 338];
        $this->client->answers['POST ' . self::INDEX . '/search'] = [
            'facetDistribution' => ['categoryIds' => ['a' => 200, 'b' => 6]],
        ];
        $this->client->answers['GET /tasks'] = ['results' => [['finishedAt' => '2026-12-30T12:30:00Z']]];
    }

    protected function tearDown(): void
    {
        date_default_timezone_set($this->timezone);
    }

    public function testItShowsWhatTheIndexHoldsInLocalTime(): void
    {
        $this->assertSame([
            'documents' => 338,
            'documentsAt' => '2026-12-30 11:00:00',
            'categories' => 206,
            'categoriesAt' => '2026-12-30 13:30:00',
            'error' => '',
        ], $this->status->get(1, 0));

        $this->assertSame(
            'foun10easysearch_s1_l0',
            $this->client->firstCallTo('GET', '/tasks')['query']['indexUids']
        );
    }

    /**
     * Meilisearch can be told to forget its finished tasks.
     */
    public function testWithoutATaskTheCategoriesAreAsOldAsTheProducts(): void
    {
        $this->client->answers['GET /tasks'] = ['results' => []];

        $this->assertSame('2026-12-30 11:00:00', $this->status->get(1, 0)['categoriesAt']);
    }

    public function testAMissingIndexIsEmptyAndNotAnError(): void
    {
        $this->client->answers['GET ' . self::INDEX] = new MeiliException('not found', 404);

        $this->assertSame(
            ['documents' => 0, 'documentsAt' => '', 'categories' => 0, 'categoriesAt' => '', 'error' => ''],
            $this->status->get(1, 0)
        );
    }

    public function testAnEmptyIndexWasNeverBuilt(): void
    {
        $this->client->answers['GET ' . self::INDEX . '/stats'] = ['numberOfDocuments' => 0];

        $this->assertSame('', $this->status->get(1, 0)['documentsAt']);
    }

    public function testAServerThatDoesNotAnswerIsAnError(): void
    {
        $this->client->answers['GET ' . self::INDEX] = new MeiliException('timed out', 0);

        $this->assertSame('timed out', $this->status->get(1, 0)['error']);
    }
}
