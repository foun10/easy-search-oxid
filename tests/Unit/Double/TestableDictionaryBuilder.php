<?php

declare(strict_types=1);

namespace foun10\EasySearch\Tests\Unit\Double;

use foun10\EasySearch\Index\DictionaryBuilder;

/**
 * DictionaryBuilder without a database: what it would store is kept, and the
 * MySQL index is a flag.
 */
class TestableDictionaryBuilder extends DictionaryBuilder
{
    /** @var array<string, array{frequency: int, source: string, raw: string}>|null */
    public ?array $stored = null;

    public bool $isCleared = false;

    public bool $hasReadMySql = false;

    protected function collectFromIndex(int $shopId, int $langId, array &$terms): void
    {
        $this->hasReadMySql = true;
    }

    protected function collectFromAttributes(int $shopId, int $langId, array &$terms): void
    {
    }

    protected function clear(int $shopId, int $langId): void
    {
        $this->isCleared = true;
    }

    protected function store(int $shopId, int $langId, array $terms): void
    {
        $this->stored = $terms;
    }
}
