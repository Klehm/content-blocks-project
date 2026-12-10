<?php

declare(strict_types=1);

namespace ContentBlocks\Tests\History;

use ContentBlocks\BlockType\AbstractBlockType;
use ContentBlocks\BlockType\BlockTypeRegistry;
use ContentBlocks\Entity\Block;
use ContentBlocks\Entity\Section;
use ContentBlocks\History\HistoryPreview;
use ContentBlocks\Rendering\BlockRendererInterface;
use ContentBlocks\Tests\Controller\ControllerTestCase;
use ContentBlocks\Tests\Controller\DependentFakeBlockType;
use ContentBlocks\Tests\Controller\FakeBlockType;
use Symfony\Component\Form\FormBuilderInterface;

final class HistoryPreviewTest extends ControllerTestCase
{
    private const HOT = 'hot';

    /** @param list<object> $entities */
    private function preview(array $entities, ?BlockTypeRegistry $registry = null): HistoryPreview
    {
        $registry ??= $this->registry();
        $renderer = $this->createMock(BlockRendererInterface::class);
        $renderer->method('renderBlock')
            ->willReturnCallback(static fn (Block $b) => '<b>' . $b->getId() . '</b>');
        $renderer->method('renderSection')
            ->willReturnCallback(static fn (Section $s) => '<s>' . $s->getId() . '</s>');

        return new HistoryPreview(
            $this->makeEm($entities),
            $renderer,
            $registry,
            $this->makeDependents($registry),
        );
    }

    private function registry(): BlockTypeRegistry
    {
        $registry = $this->makeRegistry();
        $registry->register(new class () extends AbstractBlockType {
            public function getType(): string
            {
                return 'hot';
            }

            public function getLabel(): string
            {
                return 'Hot';
            }

            public function buildForm(FormBuilderInterface $builder, array $data): void
            {
            }

            public function getDefaultData(): array
            {
                return [];
            }

            public function supportsPreviewHotReload(): bool
            {
                return true;
            }
        });

        return $registry;
    }

    /** @param array<string, mixed> $set */
    private static function op(string $t, int $id, array $set): array
    {
        return ['t' => $t, 'id' => $id, 'set' => $set];
    }

    public function testABlockDataStepShipsTheBlock(): void
    {
        $area = $this->makeArea(1);
        $section = $this->makeSection($area, 2);
        $column = $this->makeColumn($section, 3);
        $block = $this->makeBlock($column, 4, type: self::HOT);

        $payload = $this->preview([$area, $section, $column, $block])
            ->of([self::op('block', 4, ['data' => ['x' => 1]])]);

        $this->assertSame(['blocks' => [['id' => 4, 'html' => '<b>4</b>']], 'sections' => []], $payload);
    }

    public function testASectionSettingsStepShipsTheSection(): void
    {
        $area = $this->makeArea(1);
        $section = $this->makeSection($area, 2);

        $payload = $this->preview([$area, $section])
            ->of([self::op('section', 2, ['settings' => []])]);

        $this->assertSame(['blocks' => [], 'sections' => [['id' => 2, 'html' => '<s>2</s>']]], $payload);
    }

    // The section sidebar's Columns style tab: one patch of the section.
    public function testColumnSettingsShipTheirSectionOnce(): void
    {
        $area = $this->makeArea(1);
        $section = $this->makeSection($area, 2);
        $a = $this->makeColumn($section, 3);
        $b = $this->makeColumn($section, 5, 1);

        $payload = $this->preview([$area, $section, $a, $b])->of([
            self::op('section', 2, ['settings' => []]),
            self::op('column', 3, ['settings' => ['styling' => []]]),
            self::op('column', 5, ['settings' => null]),
        ]);

        $this->assertSame([['id' => 2, 'html' => '<s>2</s>']], $payload['sections'] ?? null);
    }

    public function testTheBlocksReadingAnEditedOneComeAlong(): void
    {
        $area = $this->makeArea(1);
        $section = $this->makeSection($area, 2);
        $column = $this->makeColumn($section, 3);
        $block = $this->makeBlock($column, 4, type: self::HOT);
        $total = $this->makeBlock($column, 5, 1, DependentFakeBlockType::TYPE);
        $registry = $this->registry();
        $registry->register(new DependentFakeBlockType());

        $payload = $this->preview([$area, $section, $column, $block, $total], $registry)
            ->of([self::op('block', 4, ['data' => []])]);

        $this->assertSame([['id' => 5, 'html' => '<div>5</div>']], $payload['dependents'] ?? null);
    }

    /** @return iterable<string, array{list<array<string, mixed>>}> */
    public static function reloads(): iterable
    {
        yield 'nothing applied' => [[]];
        yield 'a structure step' => [[self::op('block', 4, ['deleted' => true])]];
        yield 'data and position' => [[self::op('block', 4, ['data' => [], 'previewPosition' => 1])]];
        yield 'a viewport order' => [[self::op('section', 2, ['order' => null])]];
        yield 'a layout' => [[self::op('section', 2, ['layout' => 'two_cols'])]];
        yield 'an unknown row' => [[self::op('block', 99, ['data' => []])]];
        yield 'a type that needs its JS' => [[self::op('block', 6, ['data' => []])]];
        yield 'a deleted block' => [[self::op('block', 7, ['data' => []])]];
        yield 'a deleted column' => [[self::op('column', 8, ['settings' => []])]];
    }

    /** @param list<array<string, mixed>> $ops */
    #[\PHPUnit\Framework\Attributes\DataProvider('reloads')]
    public function testAnythingElseLeavesItToAReload(array $ops): void
    {
        $area = $this->makeArea(1);
        $section = $this->makeSection($area, 2);
        $column = $this->makeColumn($section, 3);
        $hot = $this->makeBlock($column, 4, type: self::HOT);
        $cold = $this->makeBlock($column, 6, 1, FakeBlockType::TYPE);
        $deleted = $this->makeBlock($column, 7, 2, self::HOT);
        $deleted->setDeleted(true);
        $gone = $this->makeColumn($section, 8, 1);
        $gone->setDeleted(true);

        $this->assertNull(
            $this->preview([$area, $section, $column, $hot, $cold, $deleted, $gone])->of($ops),
        );
    }
}
