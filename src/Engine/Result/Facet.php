<?php
declare(strict_types=1);

namespace foun10\EasySearch\Engine\Result;

/**
 * A filter group on the result page, e.g. colour, size or material.
 *
 * Which facets appear and in what order is configured per subshop on the
 * Attributes screen. That arrangement is stored in foun10easysearchattribute
 * rather than in a module setting, so a deployment cannot overwrite it - see
 * AttributeConfiguration.
 */
class Facet
{
    public const TYPE_LIST = 'list';
    public const TYPE_COLOR = 'color';
    public const TYPE_RANGE = 'range';

    protected string $attributeId;
    protected string $title;

    /**
     * @var FacetValue[]
     */
    protected array $values;

    protected string $type;
    protected int $position;

    /**
     * @param FacetValue[] $values
     */
    public function __construct(
        string $attributeId,
        string $title,
        array $values,
        string $type = self::TYPE_LIST,
        int $position = 0
    ) {
        $this->attributeId = $attributeId;
        $this->title = $title;
        $this->values = $values;
        $this->type = $type;
        $this->position = $position;
    }

    public function getAttributeId(): string
    {
        return $this->attributeId;
    }

    public function getTitle(): string
    {
        return $this->title;
    }

    /**
     * @return FacetValue[]
     */
    public function getValues(): array
    {
        return $this->values;
    }

    public function getType(): string
    {
        return $this->type;
    }

    public function getPosition(): int
    {
        return $this->position;
    }

    public function hasSelection(): bool
    {
        foreach ($this->values as $value) {
            if ($value->isSelected()) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return FacetValue[]
     */
    public function getSelectedValues(): array
    {
        return array_values(array_filter(
            $this->values,
            static fn (FacetValue $value): bool => $value->isSelected()
        ));
    }

    /**
     * Facets with nothing left to select are hidden by the template.
     */
    public function isEmpty(): bool
    {
        return $this->values === [];
    }
}
