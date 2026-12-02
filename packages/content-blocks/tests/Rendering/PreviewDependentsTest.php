<?php

declare(strict_types=1);

namespace ContentBlocks\Tests\Rendering;

use ContentBlocks\BlockType\AbstractBlockType;
use ContentBlocks\BlockType\BlockTypeRegistry;
use ContentBlocks\BlockType\PreviewDependentInterface;
use ContentBlocks\Entity\Block;
use ContentBlocks\Entity\Column;
use ContentBlocks\Rendering\BlockRendererInterface;
use ContentBlocks\Rendering\PreviewDependents;
use ContentBlocks\Rendering\RenderContext;
use ContentBlocks\Rendering\RenderMode;
use ContentBlocks\Tests\Controller\ControllerTestCase;
use Symfony\Component\Form\FormBuilderInterface;

final class PreviewDependentsTest extends ControllerTestCase
{
    private Column $column;

    protected function setUp(): void
    {
        $this->column = $this->makeColumn($this->makeSection($this->makeArea(1), 2), 3);
    }

    public function testNothingIsWalkedWithoutADependentType(): void
    {
        $registry = new BlockTypeRegistry();
        $registry->register(new SourceType());
        $source = $this->makeBlock($this->column, 10, type: 'source');

        $renderer = $this->createMock(BlockRendererInterface::class);
        $renderer->expects($this->never())->method('renderBlock');

        $this->assertSame([], (new PreviewDependents($registry, $renderer))->payload([$source]));
    }

    public function testABlockReadingTheChangedOneIsRenderedForThePreview(): void
    {
        $source = $this->makeBlock($this->column, 10, type: 'source');
        $total = $this->makeBlock($this->column, 11, 1, 'total');
        $this->makeBlock($this->column, 12, 2, 'source');

        $payload = $this->dependents($context)->payload([$source]);

        $this->assertSame(['dependents' => [['id' => 11, 'html' => '<div>11</div>']]], $payload);
        $this->assertSame(RenderMode::PREVIEW, $context?->mode);
        $this->assertSame($total, $this->rendered[0]);
    }

    public function testTheTypeNarrowsDownToTheBlockItTargets(): void
    {
        $source = $this->makeBlock($this->column, 10, type: 'source');
        $this->makeBlock($this->column, 11, 1, 'total')->setDraftData(['source' => 10]);
        $this->makeBlock($this->column, 12, 2, 'total')->setDraftData(['source' => 99]);

        $payload = $this->dependents()->payload([$source]);

        $this->assertSame([11], array_column($payload['dependents'] ?? [], 'id'));
    }

    public function testTheChangedBlockAndTheDeletedOnesAreLeftOut(): void
    {
        $total = $this->makeBlock($this->column, 11, type: 'total');
        $this->makeBlock($this->column, 12, 1, 'total')->setDeleted(true);
        $source = $this->makeBlock($this->column, 10, 2, 'source');
        $source->setDeleted(true);

        // A deleted source still names its dependents: the total drops it.
        $this->assertSame([11], array_column($this->dependents()->payload([$source])['dependents'] ?? [], 'id'));
        $this->assertSame([], $this->dependents()->payload([$total]));
    }

    public function testOneThatCannotBeSwappedAsksForAReload(): void
    {
        $source = $this->makeBlock($this->column, 10, type: 'source');
        $this->makeBlock($this->column, 11, 1, 'total');
        $this->makeBlock($this->column, 12, 2, 'scripted_total');

        $this->assertSame(['dependentsReload' => true], $this->dependents()->payload([$source]));
    }

    public function testARenderThatThrowsAsksForAReload(): void
    {
        $source = $this->makeBlock($this->column, 10, type: 'source');
        $this->makeBlock($this->column, 11, 1, 'total');
        $renderer = $this->createMock(BlockRendererInterface::class);
        $renderer->method('renderBlock')->willThrowException(new \RuntimeException());

        $payload = (new PreviewDependents($this->registry(), $renderer))->payload([$source]);

        $this->assertSame(['dependentsReload' => true], $payload);
    }

    public function testTheLocaleOfTheContextIsKept(): void
    {
        $source = $this->makeBlock($this->column, 10, type: 'source');
        $this->makeBlock($this->column, 11, 1, 'total');

        $this->dependents($context)->payload([$source], RenderContext::forLocale('de'));

        $this->assertSame('de', $context?->locale);
        $this->assertSame(RenderMode::PREVIEW, $context?->mode);
    }

    /** @var list<Block> */
    private array $rendered = [];

    private function dependents(?RenderContext &$context = null): PreviewDependents
    {
        $renderer = $this->createMock(BlockRendererInterface::class);
        $renderer->method('renderBlock')->willReturnCallback(
            function (Block $block, ?RenderContext $ctx) use (&$context): string {
                $this->rendered[] = $block;
                $context = $ctx;

                return '<div>' . $block->getId() . '</div>';
            },
        );

        return new PreviewDependents($this->registry(), $renderer);
    }

    private function registry(): BlockTypeRegistry
    {
        $registry = new BlockTypeRegistry();
        $registry->register(new SourceType());
        $registry->register(new TotalType('total', true));
        $registry->register(new TotalType('scripted_total', false));

        return $registry;
    }
}

final class SourceType extends AbstractBlockType
{
    public function getType(): string
    {
        return 'source';
    }

    public function getLabel(): string
    {
        return 'Source';
    }

    public function buildForm(FormBuilderInterface $builder, array $data): void
    {
    }

    public function getDefaultData(): array
    {
        return [];
    }
}

/** Reads every source, or only the one its `source` field names. */
final class TotalType extends AbstractBlockType implements PreviewDependentInterface
{
    public function __construct(private readonly string $type, private readonly bool $hot)
    {
    }

    public function getType(): string
    {
        return $this->type;
    }

    public function getLabel(): string
    {
        return 'Total';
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
        return $this->hot;
    }

    public function dependsOn(Block $block, Block $changed): bool
    {
        $target = $block->getDraftData()['source'] ?? null;

        return $changed->getType() === 'source' && ($target === null || $target === $changed->getId());
    }
}
