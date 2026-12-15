<?php

declare(strict_types=1);

namespace ContentBlocks\Kit\Tests\Block;

use ContentBlocks\Image\PassthroughImageUrlResolver;
use ContentBlocks\Kit\Block\CardBlock;
use ContentBlocks\Kit\Block\GalleryBlock;
use ContentBlocks\Kit\RichText\RichTextSanitizerFactory;
use ContentBlocks\Kit\Twig\ChoiceTokenExtension;
use ContentBlocks\Kit\Twig\RadiusExtension;
use ContentBlocks\Kit\Twig\SafeContentExtension;
use ContentBlocks\Rendering\BlockView;
use ContentBlocks\Twig\ImageExtension;
use ContentBlocks\Twig\LanguageExtension;
use PHPUnit\Framework\TestCase;
use Symfony\Bridge\Twig\Extension\TranslationExtension;
use Symfony\Component\Validator\Validation;
use Symfony\Contracts\Translation\TranslatorInterface;
use Symfony\Contracts\Translation\TranslatorTrait;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;
use Twig\TwigFunction;

/**
 * A gallery of one column: a single picture per row, or per view in the
 * slider. The card keeps 2 as its floor, its `list` layout being one per row.
 */
final class GalleryColumnsTest extends TestCase
{
    public function testTheGalleryOffersAndAcceptsOneColumn(): void
    {
        $block = new GalleryBlock();

        $this->assertSame([1, 2, 3, 4, 5, 6], array_values($this->call($block, 'choices', 'columns')));
        $this->assertCount(0, $this->validate($block, 1));
        $this->assertCount(1, $this->validate($block, 0));
        $this->assertSame(3, $block->getDefaultData()['columns'], 'the default is unchanged');
    }

    public function testAMaxColumnsOfOneOffersOneColumnOnly(): void
    {
        $block = new GalleryBlock(['max_columns' => 1]);

        $this->assertSame([1], array_values($this->call($block, 'choices', 'columns')));
    }

    public function testTheCardKeepsTwoAsItsFloor(): void
    {
        $block = new CardBlock();

        $this->assertSame(2, array_values($this->call($block, 'choices', 'columns'))[0]);
    }

    public function testOneColumnStaysOneOnAPhone(): void
    {
        $grid = $this->render(['layout' => 'grid', 'columns' => 1]);
        $this->assertStringContainsString('cb-kit-gallery--cols-1', $grid);
        $this->assertStringContainsString('--cb-kit-cols:1;', $grid);

        $this->assertStringNotContainsString('--cols-1', $this->render(['layout' => 'grid', 'columns' => 2]));
    }

    public function testASliderOfOneColumnShowsOnePictureAView(): void
    {
        $html = $this->render(['layout' => 'slider', 'columns' => 1]);

        $this->assertStringContainsString('cb-kit-gallery--slider', $html);
        $this->assertStringContainsString('--cb-kit-cols:1;', $html);
    }

    private function validate(GalleryBlock $block, int $value): \Countable
    {
        $constraint = $this->call($block, 'choiceConstraint', 'columns');

        return Validation::createValidator()->validate($value, $constraint);
    }

    private function call(object $block, string $method, string $field): mixed
    {
        return (new \ReflectionMethod($block, $method))->invoke($block, $field);
    }

    /** @param array<string, mixed> $data */
    private function render(array $data): string
    {
        $loader = new FilesystemLoader();
        $loader->addPath(\dirname(__DIR__, 2) . '/templates', 'ContentBlocksKit');

        $env = new Environment($loader, ['strict_variables' => false]);
        $env->addExtension(new ChoiceTokenExtension());
        $env->addExtension(new RadiusExtension());
        $env->addExtension(new LanguageExtension());
        $env->addExtension(new SafeContentExtension(RichTextSanitizerFactory::create()));
        $env->addExtension(new ImageExtension(new PassthroughImageUrlResolver()));
        $env->addExtension(new TranslationExtension(new class () implements TranslatorInterface {
            use TranslatorTrait;
        }));
        $env->addFunction(new TwigFunction('cb_kit_icon', static fn (): string => ''));

        $data['items'] = [['src' => '/a.jpg'], ['src' => '/b.jpg']];

        return $env->render(
            '@ContentBlocksKit/block/gallery/view.html.twig',
            ['data' => $data, 'block' => new BlockView(1, 'gallery', false)],
        );
    }
}
