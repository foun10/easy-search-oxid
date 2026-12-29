<?php

declare(strict_types=1);

namespace foun10\EasySearch\Tests\Unit\Double;

use foun10\EasySearch\Core\ModuleSettings;

/**
 * ModuleSettings with the stored values under the test's control.
 *
 * Only the read itself is replaced: types and defaults are the logic worth
 * proving. A name missing here reads as null, exactly what the shop answers for
 * a setting nobody has saved.
 */
class TestableModuleSettings extends ModuleSettings
{
    /**
     * @var array<string, mixed>
     */
    public array $stored = [];

    /**
     * @param array<string, mixed> $stored
     */
    public function __construct(array $stored = [])
    {
        $this->stored = $stored;
    }

    /**
     * @return mixed
     */
    protected function getConfigParam(string $name)
    {
        return $this->stored[$name] ?? null;
    }
}
