<?php

declare(strict_types=1);

namespace foun10\EasySearch\Tests\Unit\Core;

use foun10\EasySearch\Core\ModuleSettings;
use foun10\EasySearch\Tests\Unit\Double\TestableModuleSettings;
use PHPUnit\Framework\TestCase;

/**
 * Typed access to the module settings.
 *
 * OXID 6 hands settings back untyped and answers null for one that was never
 * stored. Both have to be invisible to the rest of the module, which runs under
 * strict_types and would fail on either.
 */
class ModuleSettingsTest extends TestCase
{
    /**
     * Every getter, with a value in the form the shop stores it.
     *
     * @return array<string, array{string, string, mixed, mixed}>
     */
    public function provideSettings(): array
    {
        return [
            'engine' => ['getEngine', 'FOUN10EASYSEARCH_ENGINE', 'meilisearch', 'meilisearch'],
            'host' => ['getMeiliHost', 'FOUN10EASYSEARCH_MEILI_HOST', 'http://meili:7700', 'http://meili:7700'],
            'key' => ['getMeiliApiKey', 'FOUN10EASYSEARCH_MEILI_KEY', 'secret', 'secret'],
            'prefix' => ['getMeiliIndexPrefix', 'FOUN10EASYSEARCH_MEILI_PREFIX', 'live', 'live'],
            'log' => ['isSearchLogEnabled', 'FOUN10EASYSEARCH_LOG_ENABLED', false, false],
            'parent attributes' => ['useParentAttributes', 'FOUN10EASYSEARCH_PARENT_ATTRIBUTES', false, false],
            'term length' => ['getMinTermLength', 'FOUN10EASYSEARCH_MIN_TERM_LENGTH', '4', 4],
            'correction' => ['isCorrectionEnabled', 'FOUN10EASYSEARCH_CORRECTION_ENABLED', false, false],
            'auto apply' => ['isCorrectionAutoApplied', 'FOUN10EASYSEARCH_CORRECTION_AUTO_APPLY', false, false],
            'max hits' => ['getCorrectionMaxHits', 'FOUN10EASYSEARCH_CORRECTION_MAX_HITS', '3', 3],
            'min frequency' => ['getCorrectionMinFrequency', 'FOUN10EASYSEARCH_CORRECTION_MIN_FREQUENCY', '5', 5],
            'notice' => ['isCorrectionHintVisible', 'FOUN10EASYSEARCH_SHOW_CORRECTION', false, false],
            'facet values' => ['getFacetValueLimit', 'FOUN10EASYSEARCH_FACET_VALUE_LIMIT', '12', 12],
            'suggest terms' => ['getSuggestTermLimit', 'FOUN10EASYSEARCH_SUGGEST_LIMIT_TERMS', '8', 8],
            'suggest products' => ['getSuggestProductLimit', 'FOUN10EASYSEARCH_SUGGEST_LIMIT_PRODUCTS', '9', 9],
        ];
    }

    /**
     * @dataProvider provideSettings
     *
     * @param mixed $stored
     * @param mixed $expected
     */
    public function testAStoredValueIsReturnedInItsOwnType(
        string $getter,
        string $name,
        $stored,
        $expected
    ): void {
        $settings = new TestableModuleSettings([$name => $stored]);

        $this->assertSame($expected, $settings->$getter());
    }

    /**
     * @dataProvider provideSettings
     */
    public function testAMissingValueFallsBackToTheDefault(string $getter, string $name): void
    {
        $settings = new TestableModuleSettings();

        $this->assertSame(ModuleSettings::DEFAULTS[$name], $settings->$getter());
    }

    /**
     * The defaults exist twice: OXID stores the ones from metadata.php, this
     * module falls back to its own. They may not disagree.
     */
    public function testTheDefaultsAreTheOnesFromTheMetadata(): void
    {
        $aModule = [];
        require __DIR__ . '/../../../metadata.php';

        $this->assertSame(
            array_column($aModule['settings'], 'value', 'name'),
            ModuleSettings::DEFAULTS
        );
    }

    public function testEveryDefaultHasAGetter(): void
    {
        $this->assertSame(
            array_keys(ModuleSettings::DEFAULTS),
            array_column($this->provideSettings(), 1)
        );
    }

    /**
     * An empty field is an answer, not a missing one.
     */
    public function testZeroAndFalseAreNotReplacedByTheDefault(): void
    {
        $settings = new TestableModuleSettings([
            'FOUN10EASYSEARCH_FACET_VALUE_LIMIT' => '0',
            'FOUN10EASYSEARCH_LOG_ENABLED' => false,
        ]);

        $this->assertSame(0, $settings->getFacetValueLimit());
        $this->assertFalse($settings->isSearchLogEnabled());
    }

    /**
     * A host pasted with a trailing space would otherwise be used verbatim and
     * fail to connect for a reason nobody can see.
     */
    public function testConnectorSettingsAreTrimmed(): void
    {
        $settings = new TestableModuleSettings(['FOUN10EASYSEARCH_MEILI_HOST' => '  http://meili:7700  ']);

        $this->assertSame('http://meili:7700', $settings->getMeiliHost());
    }

    public function testTheModuleIdAndEngineNamesAreStable(): void
    {
        $this->assertSame('foun10EasySearch', ModuleSettings::MODULE_ID);
        $this->assertSame('mysql', ModuleSettings::ENGINE_MYSQL);
        $this->assertSame('meilisearch', ModuleSettings::ENGINE_MEILISEARCH);
        $this->assertSame('null', ModuleSettings::ENGINE_NULL);
    }
}
