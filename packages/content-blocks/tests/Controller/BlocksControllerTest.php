<?php

declare(strict_types=1);

namespace ContentBlocks\Tests\Controller;

use ContentBlocks\Controller\BlocksController;
use ContentBlocks\Entity\Block;
use ContentBlocks\Entity\Column;
use ContentBlocks\Event\AfterBlockDeleteEvent;
use ContentBlocks\Event\BeforeBlockDeleteEvent;
use ContentBlocks\Security\AccessCheckerInterface;
use ContentBlocks\Security\ContentBlocksAccessDeniedException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Contracts\Translation\TranslatorInterface;

final class BlocksControllerTest extends ControllerTestCase
{
    private function makeController(
        EntityManagerInterface $em,
        bool $csrfValid = true,
        ?AccessCheckerInterface $accessChecker = null,
        ?EventDispatcher $events = null,
    ): BlocksController {
        return new BlocksController(
            $em,
            $accessChecker ?? $this->makeAccessChecker(),
            $this->makeRegistry(),
            $this->makeCsrfManager($csrfValid),
            $this->createMock(TranslatorInterface::class),
            $this->makeUnusedRenderer(),
            $this->makeJournal($em),
            null,
            $events,
        );
    }

    /**
     * A column wired into a full area graph (area #1, section #2, column #3).
     */
    private function makeGraph(): Column
    {
        $area = $this->makeArea(1);
        $section = $this->makeSection($area, 2);

        return $this->makeColumn($section, 3);
    }

    // ---------- create ----------

    public function testCreatePersistsADraftBlockWithDefaultData(): void
    {
        $column = $this->makeGraph();
        $controller = $this->makeController($this->makeEm([$column]));

        $response = $controller->create(3, $this->makeJsonRequest(['type' => FakeBlockType::TYPE]));

        $this->assertSame(Response::HTTP_OK, $response->getStatusCode());
        $this->assertCount(1, $this->persisted);
        $this->assertSame(1, $this->flushCount);

        /** @var Block $block */
        $block = $this->persisted[0];
        $this->assertSame(FakeBlockType::TYPE, $block->getType());
        $this->assertSame(['content' => 'default'], $block->getDraftData());
        $this->assertNull($block->getPublishedData());
        $this->assertSame($column, $block->getColumn());

        $payload = json_decode((string) $response->getContent(), true);
        $this->assertFalse($payload['hotReload']);
    }

    /** A block never edited is translatable too: its entries have ids. */
    public function testCreateGivesCollectionEntriesTheirIds(): void
    {
        $column = $this->makeGraph();
        $em = $this->makeEm([$column]);
        $registry = \ContentBlocks\Tests\Block\CollectionIdBackfillerTest::registry();
        $controller = new BlocksController(
            $em,
            $this->makeAccessChecker(),
            $registry,
            $this->makeCsrfManager(),
            $this->createMock(TranslatorInterface::class),
            $this->makeUnusedRenderer(),
            $this->makeJournal($em),
            \ContentBlocks\Tests\Block\CollectionIdBackfillerTest::backfillerFor($registry),
        );

        $controller->create(3, $this->makeJsonRequest(['type' => 'grid']));

        /** @var Block $block */
        $block = $this->persisted[0];
        $rows = $block->getDraftData()['rows'] ?? [];
        $this->assertIsString($rows[0]['_id'] ?? null);
        $this->assertIsString($rows[0]['cells'][1]['_id'] ?? null);
    }

    public function testCreateAppendsAfterTheLastSibling(): void
    {
        $column = $this->makeGraph();
        $this->makeBlock($column, 10, previewPosition: 0);
        $this->makeBlock($column, 11, previewPosition: 1);
        $controller = $this->makeController($this->makeEm([$column]));

        $controller->create(3, $this->makeJsonRequest(['type' => FakeBlockType::TYPE]));

        /** @var Block $block */
        $block = $this->persisted[0];
        $this->assertSame(2, $block->getPreviewPosition());
    }

    public function testCreateRejectsUnknownBlockType(): void
    {
        $column = $this->makeGraph();
        $controller = $this->makeController($this->makeEm([$column]));

        $response = $controller->create(3, $this->makeJsonRequest(['type' => 'nope']));

        $this->assertSame(Response::HTTP_BAD_REQUEST, $response->getStatusCode());
        $this->assertSame(0, $this->flushCount);
    }

    public function testCreateReturns404ForUnknownColumn(): void
    {
        $controller = $this->makeController($this->makeEm());

        $response = $controller->create(99, $this->makeJsonRequest(['type' => FakeBlockType::TYPE]));

        $this->assertSame(Response::HTTP_NOT_FOUND, $response->getStatusCode());
    }

    public function testCreateRejectsInvalidCsrf(): void
    {
        $controller = $this->makeController($this->makeEm(), csrfValid: false);

        $response = $controller->create(3, $this->makeJsonRequest(['type' => FakeBlockType::TYPE]));

        $this->assertSame(Response::HTTP_FORBIDDEN, $response->getStatusCode());
    }

    public function testCreateDeniesWriteWhenAccessCheckerRefuses(): void
    {
        $column = $this->makeGraph();
        $denier = $this->createMock(AccessCheckerInterface::class);
        $denier->method('canEdit')->willReturn(false);
        $controller = $this->makeController($this->makeEm([$column]), accessChecker: $denier);

        $this->expectException(ContentBlocksAccessDeniedException::class);
        $controller->create(3, $this->makeJsonRequest(['type' => FakeBlockType::TYPE]));
    }

    // ---------- move ----------

    public function testMoveReordersWithinTheSameColumn(): void
    {
        $column = $this->makeGraph();
        $a = $this->makeBlock($column, 10, previewPosition: 0);
        $b = $this->makeBlock($column, 11, previewPosition: 1);
        $c = $this->makeBlock($column, 12, previewPosition: 2);
        $controller = $this->makeController($this->makeEm([$column, $a, $b, $c]));

        // Move the first block to the end.
        $response = $controller->move(10, $this->makeJsonRequest(['toColumnId' => 3, 'position' => 2]));

        $payload = json_decode((string) $response->getContent(), true);
        $this->assertTrue($payload['moved']);
        $this->assertSame(2, $a->getPreviewPosition());
        $this->assertSame(0, $b->getPreviewPosition());
        $this->assertSame(1, $c->getPreviewPosition());
    }

    public function testMoveAcrossColumnsReindexesBothSides(): void
    {
        $area = $this->makeArea(1);
        $section = $this->makeSection($area, 2);
        $source = $this->makeColumn($section, 3, previewPosition: 0);
        $target = $this->makeColumn($section, 4, previewPosition: 1);
        $moving = $this->makeBlock($source, 10, previewPosition: 0);
        $staying = $this->makeBlock($source, 11, previewPosition: 1);
        $existing = $this->makeBlock($target, 12, previewPosition: 0);
        $controller = $this->makeController($this->makeEm([$source, $target, $moving]));

        $response = $controller->move(10, $this->makeJsonRequest(['toColumnId' => 4, 'position' => 0]));

        $payload = json_decode((string) $response->getContent(), true);
        $this->assertTrue($payload['moved']);
        $this->assertSame($target, $moving->getColumn());
        $this->assertSame(0, $moving->getPreviewPosition());
        $this->assertSame(1, $existing->getPreviewPosition());
        // The source's survivor was reindexed to a dense 0-based list.
        $this->assertSame(0, $staying->getPreviewPosition());
    }

    /** A rank means something only among the siblings it was set in. */
    public function testMoveAcrossColumnsDropsTheBlockRanks(): void
    {
        $area = $this->makeArea(1);
        $section = $this->makeSection($area, 2);
        $source = $this->makeColumn($section, 3, previewPosition: 0);
        $target = $this->makeColumn($section, 4, previewPosition: 1);
        $moving = $this->makeBlock($source, 10);
        $moving->setPublishedData(['title' => 'x', '_order' => ['mobile' => 1]]);
        $sibling = $this->makeBlock($source, 11, previewPosition: 1);
        $sibling->setDraftData(['_order' => ['mobile' => 0]]);
        $controller = $this->makeController($this->makeEm([$source, $target, $moving]));

        $controller->move(10, $this->makeJsonRequest(['toColumnId' => 4, 'position' => 0]));

        $this->assertSame(['title' => 'x'], $moving->getDraftData());
        $this->assertSame(['_order' => ['mobile' => 0]], $sibling->getDraftData());

        // Within its own column the ranks stay.
        $controller->move(11, $this->makeJsonRequest(['toColumnId' => 3, 'position' => 0]));
        $this->assertSame(['_order' => ['mobile' => 0]], $sibling->getDraftData());
    }

    public function testMoveAcrossColumnsPreservesTheSourceColumnDraftOrder(): void
    {
        $area = $this->makeArea(1);
        $section = $this->makeSection($area, 2);
        $source = $this->makeColumn($section, 3, previewPosition: 0);
        $target = $this->makeColumn($section, 4, previewPosition: 1);

        // Insertion order ($a then $b) — the collection's in-memory order, and
        // the *published*-position order once hydrated from the DB — is the
        // reverse of the draft order encoded in previewPosition ($b before $a).
        $moving = $this->makeBlock($source, 10, previewPosition: 1);
        $a = $this->makeBlock($source, 11, previewPosition: 2);
        $b = $this->makeBlock($source, 12, previewPosition: 0);
        $controller = $this->makeController($this->makeEm([$source, $target, $moving]));

        $controller->move(10, $this->makeJsonRequest(['toColumnId' => 4, 'position' => 0]));

        // The survivors keep their draft order (B before A), densely reindexed
        // — not reset to the published/insertion order, which would put A
        // first.
        $this->assertSame(0, $b->getPreviewPosition());
        $this->assertSame(1, $a->getPreviewPosition());
    }

    public function testMoveIgnoresDeletedSiblingsInPositionMath(): void
    {
        $column = $this->makeGraph();
        $deleted = $this->makeBlock($column, 10, previewPosition: 0);
        $deleted->setDeleted(true);
        $a = $this->makeBlock($column, 11, previewPosition: 1);
        $b = $this->makeBlock($column, 12, previewPosition: 2);
        $controller = $this->makeController($this->makeEm([$column, $a, $b]));

        // position 1 in the *visible* list = after $b once $a is removed.
        $controller->move(11, $this->makeJsonRequest(['toColumnId' => 3, 'position' => 1]));

        $this->assertSame(0, $b->getPreviewPosition());
        $this->assertSame(1, $a->getPreviewPosition());
    }

    public function testMoveRefusesATargetColumnFromAnotherArea(): void
    {
        $column = $this->makeGraph();
        $block = $this->makeBlock($column, 10);

        $otherArea = $this->makeArea(50);
        $otherSection = $this->makeSection($otherArea, 51);
        $foreignColumn = $this->makeColumn($otherSection, 52);

        $controller = $this->makeController($this->makeEm([$column, $block, $foreignColumn]));

        $response = $controller->move(10, $this->makeJsonRequest(['toColumnId' => 52, 'position' => 0]));

        $this->assertSame(Response::HTTP_FORBIDDEN, $response->getStatusCode());
        $this->assertSame(0, $this->flushCount);
    }

    public function testMoveRequiresAnIntegerToColumnId(): void
    {
        $column = $this->makeGraph();
        $block = $this->makeBlock($column, 10);
        $controller = $this->makeController($this->makeEm([$column, $block]));

        $response = $controller->move(10, $this->makeJsonRequest(['position' => 0]));

        $this->assertSame(Response::HTTP_BAD_REQUEST, $response->getStatusCode());
    }

    // ---------- duplicate ----------

    public function testDuplicateInsertsADraftCopyRightAfterTheSource(): void
    {
        $column = $this->makeGraph();
        $source = $this->makeBlock($column, 10, previewPosition: 0);
        $source->setDraftData(['content' => 'hello']);
        $tail = $this->makeBlock($column, 11, previewPosition: 1);
        $controller = $this->makeController($this->makeEm([$column, $source]));

        $response = $controller->duplicate(10, $this->makeJsonRequest());

        $this->assertCount(1, $this->persisted);
        /** @var Block $copy */
        $copy = $this->persisted[0];
        $this->assertSame(['content' => 'hello'], $copy->getDraftData());
        $this->assertNull($copy->getPublishedData());
        $this->assertSame(1, $copy->getPreviewPosition());
        $this->assertSame(2, $tail->getPreviewPosition());

        $payload = json_decode((string) $response->getContent(), true);
        $this->assertSame(10, $payload['sourceId']);
        $this->assertFalse($payload['hotReload']);
    }

    public function testDuplicateFallsBackToPublishedDataWhenNoDraft(): void
    {
        $column = $this->makeGraph();
        $source = $this->makeBlock($column, 10);
        $source->setPublishedData(['content' => 'published']);
        $controller = $this->makeController($this->makeEm([$column, $source]));

        $controller->duplicate(10, $this->makeJsonRequest());

        /** @var Block $copy */
        $copy = $this->persisted[0];
        $this->assertSame(['content' => 'published'], $copy->getDraftData());
    }

    // ---------- delete / restore ----------

    public function testDeleteSoftDeletesTheBlock(): void
    {
        $column = $this->makeGraph();
        $block = $this->makeBlock($column, 10);
        $controller = $this->makeController($this->makeEm([$column, $block]));

        $response = $controller->delete(10, $this->makeJsonRequest());

        $this->assertTrue($block->isDeleted());
        $this->assertSame(1, $this->flushCount);
        $payload = json_decode((string) $response->getContent(), true);
        $this->assertTrue($payload['deleted']);
    }

    public function testEveryBlockActionShipsTheBlocksThatReadIt(): void
    {
        $column = $this->makeGraph();
        $block = $this->makeBlock($column, 10);
        $this->makeBlock($column, 11, 1, DependentFakeBlockType::TYPE);
        $other = $this->makeColumn($column->getSection(), 4, 1);
        $em = $this->makeEm([$column, $other, $block]);
        $registry = $this->makeDependentRegistry();
        $controller = new BlocksController(
            $em,
            $this->makeAccessChecker(),
            $registry,
            $this->makeCsrfManager(),
            $this->createMock(TranslatorInterface::class),
            $this->makeUnusedRenderer(),
            $this->makeJournal($em),
            dependents: $this->makeDependents($registry),
        );
        $expected = [['id' => 11, 'html' => '<div>11</div>']];

        $moved = $controller->move(10, $this->makeJsonRequest(['toColumnId' => 4, 'position' => 0]));
        $deleted = $controller->delete(10, $this->makeJsonRequest());

        $this->assertSame($expected, json_decode((string) $moved->getContent(), true)['dependents']);
        $this->assertSame($expected, json_decode((string) $deleted->getContent(), true)['dependents']);
    }

    public function testDeleteIsBracketedByItsTwoEvents(): void
    {
        $column = $this->makeGraph();
        $block = $this->makeBlock($column, 10);
        $events = new EventDispatcher();
        $seen = [];
        foreach ([BeforeBlockDeleteEvent::class, AfterBlockDeleteEvent::class] as $name) {
            $events->addListener(
                $name,
                function (object $e) use (&$seen, $name): void {
                    $seen[] = [$name, $e->block, $e->area->getId(), $this->flushCount];
                },
            );
        }
        $controller = $this->makeController(
            $this->makeEm([$column, $block]),
            events: $events,
        );

        $controller->delete(10, $this->makeJsonRequest());

        $this->assertSame([
            [BeforeBlockDeleteEvent::class, $block, 1, 0],
            [AfterBlockDeleteEvent::class, $block, 1, 1],
        ], $seen);
    }

    public function testARefusedDeleteAnswers409AndKeepsTheBlock(): void
    {
        $column = $this->makeGraph();
        $block = $this->makeBlock($column, 10);
        $events = new EventDispatcher();
        $events->addListener(
            BeforeBlockDeleteEvent::class,
            fn (BeforeBlockDeleteEvent $e) => $e->refuse('This block is required.'),
        );
        $after = 0;
        $events->addListener(AfterBlockDeleteEvent::class, function () use (&$after): void {
            ++$after;
        });
        $controller = $this->makeController(
            $this->makeEm([$column, $block]),
            events: $events,
        );

        $response = $controller->delete(10, $this->makeJsonRequest());

        $this->assertSame(Response::HTTP_CONFLICT, $response->getStatusCode());
        $payload = json_decode((string) $response->getContent(), true);
        $this->assertSame('refused', $payload['error']);
        $this->assertSame('This block is required.', $payload['message']);
        $this->assertFalse($block->isDeleted());
        $this->assertSame(0, $this->flushCount);
        $this->assertSame(0, $after);
    }

    public function testDeleteDispatchesNothingWhenRefused(): void
    {
        $column = $this->makeGraph();
        $block = $this->makeBlock($column, 10);
        $events = new EventDispatcher();
        $seen = 0;
        foreach ([BeforeBlockDeleteEvent::class, AfterBlockDeleteEvent::class] as $name) {
            $events->addListener($name, function () use (&$seen): void {
                ++$seen;
            });
        }

        $badCsrf = $this->makeController(
            $this->makeEm([$column, $block]),
            csrfValid: false,
            events: $events,
        );
        $badCsrf->delete(10, $this->makeJsonRequest());
        $missing = $this->makeController($this->makeEm([$column]), events: $events);
        $missing->delete(99, $this->makeJsonRequest());

        $this->assertSame(0, $seen);
        $this->assertFalse($block->isDeleted());
    }

    public function testRestoreClearsTheSoftDeleteFlag(): void
    {
        $column = $this->makeGraph();
        $block = $this->makeBlock($column, 10);
        $block->setDeleted(true);
        $controller = $this->makeController($this->makeEm([$column, $block]));

        $response = $controller->restore(10, $this->makeJsonRequest());

        $this->assertFalse($block->isDeleted());
        $this->assertSame(1, $this->flushCount);
        $payload = json_decode((string) $response->getContent(), true);
        $this->assertTrue($payload['restored']);
    }

    public function testRestoreReturns404ForAnUnknownBlock(): void
    {
        $controller = $this->makeController($this->makeEm());

        $response = $controller->restore(99, $this->makeJsonRequest());

        $this->assertSame(Response::HTTP_NOT_FOUND, $response->getStatusCode());
    }

    public function testRestoreRejectsInvalidCsrf(): void
    {
        $controller = $this->makeController($this->makeEm(), csrfValid: false);

        $response = $controller->restore(10, $this->makeJsonRequest());

        $this->assertSame(Response::HTTP_FORBIDDEN, $response->getStatusCode());
    }

    public function testRestoreDeniesWriteWhenAccessCheckerRefuses(): void
    {
        $column = $this->makeGraph();
        $block = $this->makeBlock($column, 10);
        $denier = $this->createMock(AccessCheckerInterface::class);
        $denier->method('canEdit')->willReturn(false);
        $controller = $this->makeController($this->makeEm([$column, $block]), accessChecker: $denier);

        $this->expectException(ContentBlocksAccessDeniedException::class);
        $controller->restore(10, $this->makeJsonRequest());
    }

    // ---------- types ----------

    public function testTypesListsTheRegisteredBlockTypes(): void
    {
        $translator = $this->createMock(TranslatorInterface::class);
        $translator->method('trans')->willReturnArgument(0);
        $controller = new BlocksController(
            $this->makeEm(),
            $this->makeAccessChecker(),
            $this->makeRegistry(),
            $this->makeCsrfManager(),
            $translator,
            $this->makeUnusedRenderer(),
            $this->makeJournal($this->makeEm()),
        );

        $response = $controller->types();

        $payload = json_decode((string) $response->getContent(), true);
        $this->assertSame([['type' => FakeBlockType::TYPE, 'label' => 'Fake']], $payload['types']);
    }
}
