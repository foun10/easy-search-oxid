<?php
declare(strict_types=1);

namespace foun10\EasySearch\Index;

/**
 * One indexable variant, in a form no search backend is aware of.
 *
 * This is the seam that keeps a later Meilisearch move cheap: reading the
 * catalogue is by far the most expensive and most shop-specific part of
 * indexing, and it produces these objects. A Meilisearch writer consumes
 * toArray() and posts it as a JSON document; the MySql writer maps the same
 * fields onto columns. Neither influences how documents are built.
 *
 * Granularity is one row per variant, grouped back to the parent through
 * getGroupId(). Faceting on size or colour is only correct at variant level.
 */
class IndexDocument
{
    protected string $id;
    protected int $shopId;
    protected int $langId;
    protected string $articleId;
    protected string $parentId;
    protected string $groupId;
    protected string $title;
    protected string $artNum;
    protected string $ean;
    protected string $mpn;
    protected string $brand;
    protected string $manufacturerId;

    /**
     * @var string[]
     */
    protected array $categoryPaths;

    /**
     * @var array<int, array{attributeId: string, title: string, valueId: string, value: string, hex: string|null}>
     */
    protected array $attributes;

    protected string $searchText;
    protected string $boostText;
    protected float $price;
    protected float $stock;
    protected int $soldAmount;
    protected ?string $insertDate;
    protected bool $visible;

    /**
     * @var string[]
     */
    protected array $categoryIds;

    /**
     * @param string[] $categoryPaths Full paths, e.g. "Damen > Waesche > BHs"
     * @param array<int, array{attributeId: string, title: string, valueId: string, value: string, hex: string|null}> $attributes
     * @param string[] $categoryIds
     */
    public function __construct(
        string $id,
        int $shopId,
        int $langId,
        string $articleId,
        string $parentId,
        string $groupId,
        string $title,
        string $artNum,
        string $ean,
        string $mpn,
        string $brand,
        string $manufacturerId,
        array $categoryPaths,
        array $attributes,
        string $searchText,
        string $boostText,
        float $price,
        float $stock,
        int $soldAmount,
        ?string $insertDate,
        bool $visible,
        array $categoryIds = []
    ) {
        $this->id = $id;
        $this->shopId = $shopId;
        $this->langId = $langId;
        $this->articleId = $articleId;
        $this->parentId = $parentId;
        $this->groupId = $groupId;
        $this->title = $title;
        $this->artNum = $artNum;
        $this->ean = $ean;
        $this->mpn = $mpn;
        $this->brand = $brand;
        $this->manufacturerId = $manufacturerId;
        $this->categoryPaths = $categoryPaths;
        $this->attributes = $attributes;
        $this->searchText = $searchText;
        $this->boostText = $boostText;
        $this->price = $price;
        $this->stock = $stock;
        $this->soldAmount = $soldAmount;
        $this->insertDate = $insertDate;
        $this->visible = $visible;
        $this->categoryIds = $categoryIds;
    }

    public function getId(): string
    {
        return $this->id;
    }

    public function getShopId(): int
    {
        return $this->shopId;
    }

    public function getLangId(): int
    {
        return $this->langId;
    }

    public function getArticleId(): string
    {
        return $this->articleId;
    }

    public function getParentId(): string
    {
        return $this->parentId;
    }

    /**
     * Parent article for variants, own ID for standalone articles. Results are
     * collapsed on this value so a customer sees one product, not twelve
     * sizes of it.
     */
    public function getGroupId(): string
    {
        return $this->groupId;
    }

    public function getTitle(): string
    {
        return $this->title;
    }

    public function getArtNum(): string
    {
        return $this->artNum;
    }

    public function getEan(): string
    {
        return $this->ean;
    }

    public function getMpn(): string
    {
        return $this->mpn;
    }

    /**
     * The manufacturer this article belongs to, so a manufacturer listing
     * can be answered by the engine. The brand beside it is the title and
     * feeds the searchable text; only this is stable enough to filter on.
     */
    public function getManufacturerId(): string
    {
        return $this->manufacturerId;
    }

    public function getBrand(): string
    {
        return $this->brand;
    }

    /**
     * @return string[]
     */
    public function getCategoryPaths(): array
    {
        return $this->categoryPaths;
    }

    /**
     * The categories this product sits in, as IDs.
     *
     * Carried alongside the readable paths because a document store filters a
     * category listing on the document itself, where the MySql writer derives
     * a link table instead. Refreshing them stays its own operation in both
     * connectors - see IndexWriterInterface::rebuildCategories() - this is what
     * a full rebuild starts from, not what keeps them current.
     *
     * @return string[]
     */
    public function getCategoryIds(): array
    {
        return $this->categoryIds;
    }

    /**
     * @return array<int, array{attributeId: string, title: string, valueId: string, value: string, hex: string|null}>
     */
    public function getAttributes(): array
    {
        return $this->attributes;
    }

    /**
     * Normalised blob of everything searchable, including the long
     * description. Feeds the low-weight fulltext index.
     */
    public function getSearchText(): string
    {
        return $this->searchText;
    }

    /**
     * Normalised title, brand and identifiers only. Feeds the high-weight
     * fulltext index so a title hit outranks a mention buried in a
     * description.
     */
    public function getBoostText(): string
    {
        return $this->boostText;
    }

    /**
     * Effective price after article discounts, as an anonymous visitor would
     * see it. User group discounts cannot be resolved at index time and are
     * not included.
     *
     * Only ever used to sort and to filter by range - the price shown to the
     * customer still comes from the shop's own price logic.
     */
    public function getPrice(): float
    {
        return $this->price;
    }

    public function getStock(): float
    {
        return $this->stock;
    }

    public function getSoldAmount(): int
    {
        return $this->soldAmount;
    }

    public function getInsertDate(): ?string
    {
        return $this->insertDate;
    }

    /**
     * The single gate a result list filters on. Decided by
     * VisibilityResolver at index time, not reassembled per query.
     */
    public function isVisible(): bool
    {
        return $this->visible;
    }

    /**
     * Backend-neutral representation. Meilisearch can take this as-is once
     * the attribute list is flattened into filterable fields.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'shopId' => $this->shopId,
            'langId' => $this->langId,
            'articleId' => $this->articleId,
            'parentId' => $this->parentId,
            'groupId' => $this->groupId,
            'title' => $this->title,
            'artNum' => $this->artNum,
            'ean' => $this->ean,
            'mpn' => $this->mpn,
            'brand' => $this->brand,
            'manufacturerId' => $this->manufacturerId,
            'categoryPaths' => $this->categoryPaths,
            'categoryIds' => $this->categoryIds,
            'attributes' => $this->attributes,
            'searchText' => $this->searchText,
            'boostText' => $this->boostText,
            'price' => $this->price,
            'stock' => $this->stock,
            'soldAmount' => $this->soldAmount,
            'insertDate' => $this->insertDate,
            'visible' => $this->visible,
        ];
    }
}
