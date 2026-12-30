<?php

declare(strict_types=1);

namespace foun10\EasySearch\Tests\Unit\Meili;

use foun10\EasySearch\Core\SynonymConfiguration;
use foun10\EasySearch\Correction\Normalizer;
use foun10\EasySearch\Meili\IndexSchema;
use foun10\EasySearch\Meili\MeiliException;
use foun10\EasySearch\Meili\SynonymPublisher;
use foun10\EasySearch\Synonym\SynonymRule;
use foun10\EasySearch\Tests\Unit\Double\SpyMeiliClient;
use foun10\EasySearch\Tests\Unit\Double\TestableMeiliConfiguration;
use PHPUnit\Framework\TestCase;

class SynonymPublisherTest extends TestCase
{
    private const INDEX = '/indexes/foun10easysearch_s1_l0';

    private SpyMeiliClient $client;

    protected function setUp(): void
    {
        $this->client = new SpyMeiliClient();
    }

    /**
     * @param SynonymRule[] $rules
     */
    private function publish(array $rules): void
    {
        $configuration = $this->createMock(SynonymConfiguration::class);
        $configuration->method('getActiveRules')->with(1, 0)->willReturn($rules);

        (new SynonymPublisher($this->client, new TestableMeiliConfiguration(), new IndexSchema(new Normalizer()), $configuration))
            ->publish(1, 0);
    }

    public function testOnlyTheSynonymsOfTheLiveIndexAreChanged(): void
    {
        $this->publish([new SynonymRule(SynonymRule::TYPE_ONEWAY, 'Sofa', 'Couch', true)]);

        $this->assertSame(
            '{"synonyms":{"sofa":["couch"]}}',
            json_encode($this->client->firstCallTo('PATCH', self::INDEX . '/settings')['payload'])
        );
    }

    public function testRulesAreWrittenTheWayTheIndexHoldsTheWords(): void
    {
        $this->publish([
            new SynonymRule(SynonymRule::TYPE_BOTH, 'Kugeln', 'Bälle', true),
            // The same word twice once it is folded, so not a rule.
            new SynonymRule(SynonymRule::TYPE_BOTH, 'Grün', 'Gruen', true),
        ]);

        $this->assertSame(
            '{"synonyms":{"kugeln":["baelle"],"baelle":["kugeln"]}}',
            json_encode($this->client->firstCallTo('PATCH', self::INDEX . '/settings')['payload'])
        );
    }

    /**
     * Removing the last rule has to arrive too, and as {} because Meilisearch
     * refuses [].
     */
    public function testNoRulesAreAnEmptyMap(): void
    {
        $this->publish([]);

        $this->assertSame(
            '{"synonyms":{}}',
            json_encode($this->client->firstCallTo('PATCH', self::INDEX . '/settings')['payload'])
        );
    }

    /**
     * Meilisearch would create the index.
     */
    public function testWithoutAnIndexNothingIsSent(): void
    {
        $this->client->answers['GET ' . self::INDEX] = new MeiliException('not found', 404);

        $this->publish([]);

        $this->assertSame(['GET ' . self::INDEX], $this->client->trace());
    }

    public function testAServerThatDoesNotAnswerIsReported(): void
    {
        $this->client->answers['GET ' . self::INDEX] = new MeiliException('timed out', 0);

        $this->expectException(MeiliException::class);

        $this->publish([]);
    }
}
