<?php

declare(strict_types=1);

namespace ContentBlocks\I18n\Tests\Storage;

use ContentBlocks\I18n\Entity\BlockTranslation;
use ContentBlocks\I18n\Repository\BlockTranslationRepository;
use ContentBlocks\I18n\Storage\TranslationStore;
use ContentBlocks\I18n\Tests\Fixtures\Entities;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;

final class TranslationStoreTest extends TestCase
{
    public function testAPrefetchedAreaAnswersEveryBlockWithoutAQueryEach(): void
    {
        $translated = Entities::block(1);
        $untranslated = Entities::block(2);
        $area = Entities::area(10, $translated, $untranslated);
        $row = new BlockTranslation($translated, 'en');

        $repository = $this->createMock(BlockTranslationRepository::class);
        $repository->method('findForArea')->willReturn([$row]);
        // The ids come from one scalar query: the tree is never walked.
        $repository->expects($this->once())->method('nodeIds')
            ->willReturn(['sections' => [], 'columns' => [], 'blocks' => [1, 2]]);
        $repository->expects($this->never())->method('findOneFor');

        $store = new TranslationStore($repository, $this->createMock(EntityManagerInterface::class));
        $store->prefetchArea($area, 'en');

        $this->assertSame($row, $store->find($translated, 'en'));
        $this->assertNull($store->find($untranslated, 'en'));
    }

    public function testABlockTheAreaDidNotListIsStillLookedUp(): void
    {
        $known = Entities::block(1);
        $added = Entities::block(3);
        $area = Entities::area(10, $known);

        $repository = $this->createMock(BlockTranslationRepository::class);
        $repository->method('findForArea')->willReturn([]);
        $repository->method('nodeIds')
            ->willReturn(['sections' => [], 'columns' => [], 'blocks' => [1]]);
        $repository->expects($this->once())->method('findOneFor')
            ->with($added, 'en')->willReturn(null);

        $store = new TranslationStore($repository, $this->createMock(EntityManagerInterface::class));
        $store->prefetchArea($area, 'en');

        $this->assertNull($store->find($known, 'en'));
        $this->assertNull($store->find($added, 'en'));
    }

    public function testWarmingEveryLocaleListsNoAbsentRow(): void
    {
        $repository = $this->createMock(BlockTranslationRepository::class);
        $repository->method('findForArea')->willReturn([]);
        $repository->expects($this->never())->method('nodeIds');

        $store = new TranslationStore($repository, $this->createMock(EntityManagerInterface::class));
        $store->prefetchArea(Entities::area(10, Entities::block(1)));
    }
}
