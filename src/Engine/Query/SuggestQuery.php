<?php
declare(strict_types=1);

namespace foun10\EasySearch\Engine\Query;

/**
 * Request from the suggest box. Deliberately narrow: the endpoint is called on
 * every (debounced) keystroke, so it asks for as little as it can get away
 * with.
 */
class SuggestQuery
{
    protected string $term;
    protected int $shopId;
    protected int $langId;
    protected int $termLimit;
    protected int $productLimit;
    protected int $categoryLimit;
    protected int $brandLimit;

    public function __construct(
        string $term,
        int $shopId,
        int $langId,
        int $termLimit = 6,
        int $productLimit = 6,
        int $categoryLimit = 3,
        int $brandLimit = 3
    ) {
        $this->term = $term;
        $this->shopId = $shopId;
        $this->langId = $langId;
        $this->termLimit = $termLimit;
        $this->productLimit = $productLimit;
        $this->categoryLimit = $categoryLimit;
        $this->brandLimit = $brandLimit;
    }

    public function getTerm(): string
    {
        return $this->term;
    }

    public function getShopId(): int
    {
        return $this->shopId;
    }

    public function getLangId(): int
    {
        return $this->langId;
    }

    public function getTermLimit(): int
    {
        return $this->termLimit;
    }

    public function getProductLimit(): int
    {
        return $this->productLimit;
    }

    public function getCategoryLimit(): int
    {
        return $this->categoryLimit;
    }

    public function getBrandLimit(): int
    {
        return $this->brandLimit;
    }
}
