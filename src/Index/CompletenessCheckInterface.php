<?php
declare(strict_types=1);

namespace foun10\EasySearch\Index;

/**
 * An index writer that can check a finished rebuild before it goes live.
 *
 * Separate from IndexWriterInterface, so a writer that does not support it
 * keeps working.
 */
interface CompletenessCheckInterface
{
    /**
     * How many documents the whole run has written. commit() refuses to publish
     * an index that holds fewer.
     */
    public function expectDocuments(int $count): void;
}
