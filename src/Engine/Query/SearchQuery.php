<?php
declare(strict_types=1);

namespace foun10\EasySearch\Engine\Query;

/**
 * Immutable description of a search request.
 *
 * Filled both by the search page and by the category page: on the category
 * page the term stays empty and the result is narrowed by categoryId plus
 * filters only. That way search and navigation share one facet calculation.
 */
class SearchQuery
{
    public const SORT_RELEVANCE = 'relevance';
    public const SORT_PRICE_ASC = 'price_asc';
    public const SORT_PRICE_DESC = 'price_desc';
    public const SORT_TITLE_ASC = 'title_asc';
    public const SORT_NEWEST = 'newest';
    public const SORT_BESTSELLER = 'bestseller';

    public const SORT_OPTIONS = [
        self::SORT_RELEVANCE,
        self::SORT_PRICE_ASC,
        self::SORT_PRICE_DESC,
        self::SORT_TITLE_ASC,
        self::SORT_NEWEST,
        self::SORT_BESTSELLER,
    ];

    protected string $term;
    protected int $shopId;
    protected int $langId;

    /**
     * @var FacetFilter[]
     */
    protected array $filters;

    protected string $sort;
    protected int $offset;
    protected int $limit;
    protected ?string $categoryId;
    protected ?string $manufacturerId;
    protected ?float $priceFrom;
    protected ?float $priceTo;
    protected bool $allowCorrection;

    /**
     * @param FacetFilter[] $filters
     */
    public function __construct(
        string $term,
        int $shopId,
        int $langId,
        array $filters = [],
        string $sort = self::SORT_RELEVANCE,
        int $offset = 0,
        int $limit = 24,
        ?string $categoryId = null,
        ?string $manufacturerId = null,
        ?float $priceFrom = null,
        ?float $priceTo = null,
        bool $allowCorrection = true
    ) {
        $this->term = $term;
        $this->shopId = $shopId;
        $this->langId = $langId;
        $this->filters = $filters;
        $this->sort = $sort;
        $this->offset = $offset;
        $this->limit = $limit;
        $this->categoryId = $categoryId;
        $this->manufacturerId = $manufacturerId;
        $this->priceFrom = $priceFrom;
        $this->priceTo = $priceTo;
        $this->allowCorrection = $allowCorrection;
    }

    public function getTerm(): string
    {
        return $this->term;
    }

    public function hasTerm(): bool
    {
        return trim($this->term) !== '';
    }

    public function getShopId(): int
    {
        return $this->shopId;
    }

    public function getLangId(): int
    {
        return $this->langId;
    }

    /**
     * @return FacetFilter[]
     */
    public function getFilters(): array
    {
        return $this->filters;
    }

    public function getSort(): string
    {
        return $this->sort;
    }

    public function getOffset(): int
    {
        return $this->offset;
    }

    public function getLimit(): int
    {
        return $this->limit;
    }

    public function getCategoryId(): ?string
    {
        return $this->categoryId;
    }

    public function getManufacturerId(): ?string
    {
        return $this->manufacturerId;
    }

    public function getPriceFrom(): ?float
    {
        return $this->priceFrom;
    }

    public function getPriceTo(): ?float
    {
        return $this->priceTo;
    }

    public function isCorrectionAllowed(): bool
    {
        return $this->allowCorrection;
    }

    /**
     * Builds the query for the second pass with a corrected term. Correction
     * is switched off on the copy so no correction loop can occur.
     * @return static
     */
    public function withCorrectedTerm(string $term)
    {
        return new static(
            $term,
            $this->shopId,
            $this->langId,
            $this->filters,
            $this->sort,
            $this->offset,
            $this->limit,
            $this->categoryId,
            $this->manufacturerId,
            $this->priceFrom,
            $this->priceTo,
            false
        );
    }

    /**
     * Copy that asks for a different number of hits.
     *
     * For the facet endpoint, which wants the facets and the total but none of
     * the products - the offcanvas is deciding what to select, the list behind
     * it does not change until the customer applies. Zero is not passed to an
     * engine (Meilisearch refuses a page size of 0), so the caller asks for one
     * and ignores it.
     * @return static
     */
    public function withLimit(int $limit)
    {
        return new static(
            $this->term,
            $this->shopId,
            $this->langId,
            $this->filters,
            $this->sort,
            $this->offset,
            max(1, $limit),
            $this->categoryId,
            $this->manufacturerId,
            $this->priceFrom,
            $this->priceTo,
            $this->allowCorrection
        );
    }

    /**
     * Copy without one facet filter. Needed to calculate a facet's hit counts
     * without its own selection applied.
     * @return static
     */
    public function withoutFilter(string $attributeId)
    {
        $filters = array_values(array_filter(
            $this->filters,
            static fn (FacetFilter $filter): bool => $filter->getAttributeId() !== $attributeId
        ));

        return new static(
            $this->term,
            $this->shopId,
            $this->langId,
            $filters,
            $this->sort,
            $this->offset,
            $this->limit,
            $this->categoryId,
            $this->manufacturerId,
            $this->priceFrom,
            $this->priceTo,
            $this->allowCorrection
        );
    }
}
