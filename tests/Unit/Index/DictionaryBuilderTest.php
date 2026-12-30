<?php

declare(strict_types=1);

namespace foun10\EasySearch\Tests\Unit\Index;

use foun10\EasySearch\Core\ModuleSettings;
use foun10\EasySearch\Correction\ColognePhonetic;
use foun10\EasySearch\Correction\Normalizer;
use foun10\EasySearch\Index\DictionaryBuilder;
use foun10\EasySearch\Index\Meili\MeiliDictionarySource;
use foun10\EasySearch\Meili\MeiliException;
use foun10\EasySearch\Tests\Unit\Double\TestableDictionaryBuilder;
use foun10\EasySearch\Tests\Unit\Double\TestableIndexTables;
use PHPUnit\Framework\TestCase;

/**
 * Which index the dictionary is derived from. It used to be the MySQL one
 * always, so a shop that only fills Meilisearch had no suggestions.
 */
class DictionaryBuilderTest extends TestCase
{
    private function builder(string $engine, callable $read): TestableDictionaryBuilder
    {
        $source = $this->createMock(MeiliDictionarySource::class);
        $source->method('read')->willReturnCallback($read);
        $settings = $this->createMock(ModuleSettings::class);
        $settings->method('getEngine')->willReturn($engine);

        return new TestableDictionaryBuilder(
            new Normalizer(),
            new ColognePhonetic(),
            new TestableIndexTables(),
            $source,
            $settings
        );
    }

    /**
     * @return \Generator<int, array<string, mixed>>
     */
    private function catalogue(): \Generator
    {
        $red = ['brand' => 'Marke', 'categoryPaths' => ['Damen > Blusen'], 'attributeValues' => ['Rot']];

        yield ['title' => 'Seidenbluse', 'visible' => true] + $red;
        yield ['title' => 'Seidenbluse', 'visible' => true] + $red;
        yield ['title' => 'Ausverkauft', 'visible' => false] + $red;
    }

    public function testOnMeilisearchTheTermsComeFromItsIndex(): void
    {
        $builder = $this->builder(ModuleSettings::ENGINE_MEILISEARCH, fn (): \Generator => $this->catalogue());

        $count = $builder->build(1, 0);

        $this->assertFalse($builder->hasReadMySql);
        $this->assertSame(count($builder->stored), $count);
        $this->assertSame(10, $builder->stored['seidenbluse']['frequency'], 'twice, five points each');
        $this->assertSame(DictionaryBuilder::SOURCE_TITLE, $builder->stored['seidenbluse']['source']);
        $this->assertSame(DictionaryBuilder::SOURCE_BRAND, $builder->stored['marke']['source']);
        $this->assertSame(DictionaryBuilder::SOURCE_CATEGORY, $builder->stored['blusen']['source']);
        $this->assertSame(2, $builder->stored['rot']['frequency'], 'once per value, not per product');
        $this->assertArrayNotHasKey('ausverkauft', $builder->stored, 'nobody can reach it');
    }

    public function testOnMySqlMeilisearchIsNotAsked(): void
    {
        $builder = $this->builder(ModuleSettings::ENGINE_MYSQL, function (): void {
            $this->fail('asked Meilisearch');
        });

        $builder->build(1, 0);

        $this->assertTrue($builder->hasReadMySql);
    }

    /**
     * The console can fill the engine the shop is not using.
     */
    public function testTheEngineCanBeNamed(): void
    {
        $builder = $this->builder(ModuleSettings::ENGINE_MYSQL, fn (): \Generator => $this->catalogue());

        $builder->build(1, 0, ModuleSettings::ENGINE_MEILISEARCH);

        $this->assertFalse($builder->hasReadMySql);
        $this->assertArrayHasKey('seidenbluse', $builder->stored);
    }

    public function testAFailedReadKeepsTheOldDictionary(): void
    {
        $builder = $this->builder(ModuleSettings::ENGINE_MEILISEARCH, static function (): void {
            throw new MeiliException('timed out');
        });

        try {
            $builder->build(1, 0);
            $this->fail('no exception');
        } catch (MeiliException $exception) {
            $this->assertFalse($builder->isCleared);
        }
    }
}
