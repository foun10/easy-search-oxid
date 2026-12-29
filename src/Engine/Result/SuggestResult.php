<?php
declare(strict_types=1);

namespace foun10\EasySearch\Engine\Result;

/**
 * Payload of the suggest endpoint.
 *
 * Like SearchResult, this carries IDs rather than rendered product data. The
 * controller loads the articles and builds the JSON, so titles, pictures,
 * links and prices always come from the shop and can never go stale between
 * two reindexes.
 *
 * Everything here is a plain scalar array - the controller resolves the IDs
 * into article data and serialises the result itself.
 */
class SuggestResult
{
    /**
     * @var string[]
     */
    protected array $terms;

    /**
     * @var string[]
     */
    protected array $productIds;

    /**
     * @var string[]
     */
    protected array $categoryIds;

    /**
     * @var string[]
     */
    protected array $brandIds;

    protected int $totalCount;

    /**
     * @param string[] $terms      Completed or corrected search terms
     * @param string[] $productIds Parent article IDs
     * @param string[] $categoryIds
     * @param string[] $brandIds
     */
    public function __construct(
        array $terms = [],
        array $productIds = [],
        array $categoryIds = [],
        array $brandIds = [],
        int $totalCount = 0
    ) {
        $this->terms = $terms;
        $this->productIds = $productIds;
        $this->categoryIds = $categoryIds;
        $this->brandIds = $brandIds;
        $this->totalCount = $totalCount;
    }

    /**
     * @return static
     */
    public static function empty()
    {
        return new static();
    }

    /**
     * @return string[]
     */
    public function getTerms(): array
    {
        return $this->terms;
    }

    /**
     * @return string[]
     */
    public function getProductIds(): array
    {
        return $this->productIds;
    }

    /**
     * @return string[]
     */
    public function getCategoryIds(): array
    {
        return $this->categoryIds;
    }

    /**
     * @return string[]
     */
    public function getBrandIds(): array
    {
        return $this->brandIds;
    }

    /**
     * Hits the full search would return for this term. Drives the
     * "show all N results" link at the foot of the dropdown.
     */
    public function getTotalCount(): int
    {
        return $this->totalCount;
    }

    public function isEmpty(): bool
    {
        return $this->terms === []
            && $this->productIds === []
            && $this->categoryIds === []
            && $this->brandIds === [];
    }
}
