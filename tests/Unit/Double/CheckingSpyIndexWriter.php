<?php

declare(strict_types=1);

namespace foun10\EasySearch\Tests\Unit\Double;

use foun10\EasySearch\Index\CompletenessCheckInterface;

/**
 * SpyIndexWriter that also takes the number of documents of the run.
 */
class CheckingSpyIndexWriter extends SpyIndexWriter implements CompletenessCheckInterface
{
    public function expectDocuments(int $count): void
    {
        $this->steps[] = 'expect ' . $count;
    }
}
