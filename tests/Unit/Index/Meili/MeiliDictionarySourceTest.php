<?php

declare(strict_types=1);

namespace foun10\EasySearch\Tests\Unit\Index\Meili;

use foun10\EasySearch\Core\AttributeConfiguration;
use foun10\EasySearch\Index\Meili\MeiliDictionarySource;
use foun10\EasySearch\Meili\IndexSchema;
use foun10\EasySearch\Meili\MeiliException;
use foun10\EasySearch\Tests\Unit\Double\SpyMeiliClient;
use foun10\EasySearch\Tests\Unit\Double\TestableMeiliConfiguration;
use PHPUnit\Framework\TestCase;

class MeiliDictionarySourceTest extends TestCase
{
    private const DOCUMENTS = '/indexes/foun10easysearch_s1_l0/documents';

    private SpyMeiliClient $client;

    private MeiliDictionarySource $source;

    protected function setUp(): void
    {
        $this->client = new SpyMeiliClient();
        $attributes = $this->createMock(AttributeConfiguration::class);
        $attributes->method('getFacetAttributeIds')->willReturn(['color']);
        $this->source = new MeiliDictionarySource($this->client, new TestableMeiliConfiguration(), $attributes);
    }

    public function testItReadsEveryPageAndTheLabelsOfTheFilters(): void
    {
        $documents = [
            ['title' => 'Bluse', 'brand' => 'Marke', 'categoryPaths' => ['Damen > Blusen'], 'visible' => true,
                'fl_color' => [IndexSchema::encodeFacetValue('id1', 'Rot')]],
            ['title' => 'Hose', 'visible' => false],
        ];
        $this->client->answers['GET ' . self::DOCUMENTS] = static fn (array $call): array => [
            'results' => array_slice($documents, (int) $call['query']['offset'], 1),
        ];

        $read = iterator_to_array($this->source->read(1, 0), false);

        $this->assertSame([
            ['title' => 'Bluse', 'brand' => 'Marke', 'categoryPaths' => ['Damen > Blusen'],
                'attributeValues' => ['Rot'], 'visible' => true],
            ['title' => 'Hose', 'brand' => '', 'categoryPaths' => [], 'attributeValues' => [], 'visible' => false],
        ], $read);
        $this->assertSame(
            'title,brand,categoryPaths,visible,fl_color',
            $this->client->firstCallTo('GET', self::DOCUMENTS)['query']['fields']
        );
        $this->assertSame([0, 1, 2], array_column(array_column($this->client->calls, 'query'), 'offset'));
    }

    /**
     * An empty answer would empty the dictionary.
     */
    public function testAMissingIndexIsAnErrorAndNotAnEmptyCatalogue(): void
    {
        $this->client->answers['GET ' . self::DOCUMENTS] = new MeiliException('not found', 404);

        $this->expectException(MeiliException::class);

        iterator_to_array($this->source->read(1, 0), false);
    }
}
