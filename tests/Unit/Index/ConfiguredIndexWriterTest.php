<?php

declare(strict_types=1);

namespace foun10\EasySearch\Tests\Unit\Index;

use foun10\EasySearch\Index\ConfiguredIndexWriter;
use foun10\EasySearch\Index\IndexWriterLocator;
use foun10\EasySearch\Index\Meili\MeiliIndexWriter;
use foun10\EasySearch\Tests\Unit\Double\SpyIndexWriter;
use PHPUnit\Framework\TestCase;

class ConfiguredIndexWriterTest extends TestCase
{
    public function testTheNumberOfDocumentsReachesAWriterThatChecksIt(): void
    {
        $writer = $this->createMock(MeiliIndexWriter::class);
        $writer->expects($this->once())->method('expectDocuments')->with(338);
        $locator = $this->createMock(IndexWriterLocator::class);
        $locator->method('getConfigured')->willReturn($writer);

        (new ConfiguredIndexWriter($locator))->expectDocuments(338);
    }

    public function testAWriterThatDoesNotCheckIsLeftAlone(): void
    {
        $writer = new SpyIndexWriter();
        $locator = $this->createMock(IndexWriterLocator::class);
        $locator->method('getConfigured')->willReturn($writer);

        (new ConfiguredIndexWriter($locator))->expectDocuments(338);

        $this->assertSame([], $writer->steps);
    }
}
