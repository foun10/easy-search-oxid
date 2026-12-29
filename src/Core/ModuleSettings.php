<?php
declare(strict_types=1);

namespace foun10\EasySearch\Core;

use OxidEsales\Eshop\Core\Registry;

/**
 * Typed access to the module settings.
 *
 * OXID 6 loads the settings of every module into the shop configuration when a
 * request starts, so a read costs no query. It hands them back untyped, though:
 * numbers arrive as strings, and a setting nobody has saved yet is simply null.
 * This class is the one place that knows the types and the defaults.
 *
 * All values are resolved per subshop, so the shops of one installation can
 * run different facet sets and correction thresholds from the same code.
 */
class ModuleSettings
{
    public const MODULE_ID = 'foun10EasySearch';

    public const ENGINE_MYSQL = 'mysql';
    public const ENGINE_MEILISEARCH = 'meilisearch';
    public const ENGINE_NULL = 'null';

    /**
     * What applies while the shop has no stored value - between a deployment
     * that adds a setting and the configuration run that stores it. The same
     * values as in metadata.php, which ModuleSettingsTest holds them to.
     */
    public const DEFAULTS = [
        'FOUN10EASYSEARCH_ENGINE' => self::ENGINE_MYSQL,
        'FOUN10EASYSEARCH_MEILI_HOST' => '',
        'FOUN10EASYSEARCH_MEILI_KEY' => '',
        'FOUN10EASYSEARCH_MEILI_PREFIX' => '',
        'FOUN10EASYSEARCH_LOG_ENABLED' => true,
        'FOUN10EASYSEARCH_PARENT_ATTRIBUTES' => true,
        'FOUN10EASYSEARCH_MIN_TERM_LENGTH' => 2,
        'FOUN10EASYSEARCH_CORRECTION_ENABLED' => true,
        'FOUN10EASYSEARCH_CORRECTION_AUTO_APPLY' => true,
        'FOUN10EASYSEARCH_CORRECTION_MAX_HITS' => 0,
        'FOUN10EASYSEARCH_CORRECTION_MIN_FREQUENCY' => 2,
        'FOUN10EASYSEARCH_SHOW_CORRECTION' => true,
        'FOUN10EASYSEARCH_FACET_VALUE_LIMIT' => 30,
        'FOUN10EASYSEARCH_SUGGEST_LIMIT_TERMS' => 6,
        'FOUN10EASYSEARCH_SUGGEST_LIMIT_PRODUCTS' => 6,
    ];

    public function getEngine(): string
    {
        return $this->readString('FOUN10EASYSEARCH_ENGINE');
    }

    /**
     * Fallback for the Meilisearch host, used when the environment does not
     * name one. MeiliConfiguration reads MEILI_HOST first - a URL committed
     * into var/configuration would otherwise follow the release from staging
     * into production.
     */
    public function getMeiliHost(): string
    {
        return $this->readString('FOUN10EASYSEARCH_MEILI_HOST');
    }

    public function getMeiliApiKey(): string
    {
        return $this->readString('FOUN10EASYSEARCH_MEILI_KEY');
    }

    public function getMeiliIndexPrefix(): string
    {
        return $this->readString('FOUN10EASYSEARCH_MEILI_PREFIX');
    }

    protected function readString(string $name): string
    {
        return trim((string) $this->read($name));
    }

    protected function readInteger(string $name): int
    {
        return (int) $this->read($name);
    }

    protected function readBoolean(string $name): bool
    {
        return (bool) $this->read($name);
    }

    /**
     * @return mixed
     */
    protected function read(string $name)
    {
        $value = $this->getConfigParam($name);

        return $value === null ? self::DEFAULTS[$name] : $value;
    }

    /**
     * Its own method so the types and defaults above can be tested without a
     * shop. Same shape as VisibilityResolver::isStockEnabled().
     *
     * Deliberately not Config::getShopConfVar(): that one queries oxconfig on
     * every call and leaves the shared database connection in another fetch
     * mode - see DatabaseHelper.
     *
     * @return mixed
     */
    protected function getConfigParam(string $name)
    {
        return Registry::getConfig()->getConfigParam($name);
    }

    /**
     * Whether searches are counted for the top and zero-hit lists.
     */
    public function isSearchLogEnabled(): bool
    {
        return $this->readBoolean('FOUN10EASYSEARCH_LOG_ENABLED');
    }

    /**
     * Whether a variant inherits the attributes assigned to its parent.
     *
     * Depends entirely on how the catalogue is maintained. Where the parent
     * carries only what all its variants share - material, care symbols -
     * inheriting is right. Where it carries the union of its variants' values,
     * as some ERP exports do, every variant ends up claiming every size its
     * siblings have, and the size filter stops meaning anything.
     */
    public function useParentAttributes(): bool
    {
        return $this->readBoolean('FOUN10EASYSEARCH_PARENT_ATTRIBUTES');
    }

    public function getMinTermLength(): int
    {
        return $this->readInteger('FOUN10EASYSEARCH_MIN_TERM_LENGTH');
    }

    public function isCorrectionEnabled(): bool
    {
        return $this->readBoolean('FOUN10EASYSEARCH_CORRECTION_ENABLED');
    }

    /**
     * Whether a correction may replace the entered term automatically, or
     * should only ever be offered as "Did you mean ...?".
     */
    public function isCorrectionAutoApplied(): bool
    {
        return $this->readBoolean('FOUN10EASYSEARCH_CORRECTION_AUTO_APPLY');
    }

    /**
     * Correction only kicks in at or below this hit count. 0 means: only when
     * the original term found nothing at all.
     */
    public function getCorrectionMaxHits(): int
    {
        return $this->readInteger('FOUN10EASYSEARCH_CORRECTION_MAX_HITS');
    }

    /**
     * Dictionary terms below this catalogue frequency are not offered as a
     * correction - guards against correcting towards typos that made it into
     * product data.
     */
    public function getCorrectionMinFrequency(): int
    {
        return $this->readInteger('FOUN10EASYSEARCH_CORRECTION_MIN_FREQUENCY');
    }

    /**
     * Whether the frontend shows the "showing results for ..." notice at all.
     *
     * Separate from FOUN10EASYSEARCH_CORRECTION_ENABLED on purpose: correction can
     * keep rescuing zero-hit searches while the notice stays hidden, which is
     * what a shop wants if the wording does not fit its tone.
     */
    public function isCorrectionHintVisible(): bool
    {
        return $this->readBoolean('FOUN10EASYSEARCH_SHOW_CORRECTION');
    }

    public function getFacetValueLimit(): int
    {
        return $this->readInteger('FOUN10EASYSEARCH_FACET_VALUE_LIMIT');
    }

    public function getSuggestTermLimit(): int
    {
        return $this->readInteger('FOUN10EASYSEARCH_SUGGEST_LIMIT_TERMS');
    }

    public function getSuggestProductLimit(): int
    {
        return $this->readInteger('FOUN10EASYSEARCH_SUGGEST_LIMIT_PRODUCTS');
    }
}
