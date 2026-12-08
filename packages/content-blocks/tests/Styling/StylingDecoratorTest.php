<?php

declare(strict_types=1);

namespace ContentBlocks\Tests\Styling;

use ContentBlocks\Block\BlockDecoratorCollection;
use ContentBlocks\ContentBlocksBundle;
use ContentBlocks\Entity\Block;
use ContentBlocks\Entity\Section;
use ContentBlocks\Section\SectionDecoratorCollection;
use ContentBlocks\Styling\StylingDecoration;
use ContentBlocks\Styling\StylingDecoratorInterface;
use ContentBlocks\Styling\StylingTarget;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\Argument\TaggedIteratorArgument;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * One host class renders a `StylingType` field on sections and on blocks, and
 * speaks after the built-in decorators.
 */
final class StylingDecoratorTest extends TestCase
{
    public function testOneClassDecoratesBothTargetsAfterTheBuiltInOnes(): void
    {
        $container = $this->container();
        $styling = ['backgroundColor' => '#ffffff', 'zIndex' => 3];

        $section = $container->get(SectionDecoratorCollection::class)->decorate(['styling' => $styling], new Section());
        $this->assertContains('z-section', $section->classes);
        $this->assertSame('3', $section->inlineStyles['z-index']);
        $this->assertSame('red', $section->inlineStyles['--cb-s-bg'], 'the host value wins');

        $block = $container->get(BlockDecoratorCollection::class)->decorate(['styling' => $styling], new Block());
        $this->assertContains('z-block', $block->classes);
        $this->assertSame('red', $block->inlineStyles['--cb-b-bg']);
        $this->assertSame(['data-z' => '3'], $block->attributes);
    }

    public function testNothingIsAskedWithoutStyling(): void
    {
        $container = $this->container();

        $section = $container->get(SectionDecoratorCollection::class)->decorate(['styling' => []], new Section());
        $block = $container->get(BlockDecoratorCollection::class)->decorate(['styling' => 'x'], new Block());

        $this->assertSame([], $section->classes);
        $this->assertSame([], $block->classes);
    }

    private function container(): ContainerBuilder
    {
        $container = new ContainerBuilder();
        (new ContentBlocksBundle())->build($container);

        // In the order config/services.php declares them.
        $shipped = new ContainerBuilder();
        (new \Symfony\Component\DependencyInjection\Loader\PhpFileLoader(
            $shipped,
            new \Symfony\Component\Config\FileLocator(\dirname(__DIR__, 2) . '/config'),
        ))->load('services.php');
        foreach (array_keys($shipped->getDefinitions()) as $id) {
            if (preg_match('/\\\\Styling(Section|Block)Decorator$/', $id) === 1) {
                $container->register($id, $id)->setAutoconfigured(true);
            } elseif (str_ends_with($id, '\\StylingDecoratorBridge')) {
                $container->register($id, $id)->setAutoconfigured(true)
                    ->setArguments([new TaggedIteratorArgument('content_blocks.styling_decorator')]);
            }
        }
        $container->register(HostZIndex::class, HostZIndex::class)->setAutoconfigured(true);
        foreach (['section' => SectionDecoratorCollection::class, 'block' => BlockDecoratorCollection::class] as $kind => $id) {
            $container->register($id, $id)->setPublic(true)
                ->setArguments([new TaggedIteratorArgument('content_blocks.' . $kind . '_decorator')]);
        }
        $container->compile();

        return $container;
    }
}

final class HostZIndex implements StylingDecoratorInterface
{
    public function decorate(array $styling, StylingTarget $target): StylingDecoration
    {
        $z = (string) ($styling['zIndex'] ?? 0);
        $section = $target === StylingTarget::Section;

        return new StylingDecoration(
            [$section ? 'z-section' : 'z-block'],
            ['data-z' => $z],
            ['z-index' => $z, $section ? '--cb-s-bg' : '--cb-b-bg' => 'red'],
        );
    }
}
