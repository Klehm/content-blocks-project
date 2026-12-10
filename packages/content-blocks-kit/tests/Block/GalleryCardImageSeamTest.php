<?php

declare(strict_types=1);

namespace ContentBlocks\Kit\Tests\Block;

use ContentBlocks\Image\ImageUrlResolverInterface;
use ContentBlocks\Image\PassthroughImageUrlResolver;
use ContentBlocks\Image\ResolvedImage;
use ContentBlocks\Kit\RichText\RichTextSanitizerFactory;
use ContentBlocks\Kit\Twig\ChoiceTokenExtension;
use ContentBlocks\Kit\Twig\RadiusExtension;
use ContentBlocks\Kit\Twig\SafeContentExtension;
use ContentBlocks\Rendering\BlockView;
use ContentBlocks\Twig\ColorToneExtension;
use ContentBlocks\Twig\ImageExtension;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;

/**
 * The image block is not the only place the kit renders a picture: gallery
 * items and card media do too, and a seam that covered one of the three would
 * leave a host's optimization half-applied.
 *
 * These two views are fluid — the width of a grid cell is a CSS matter — so
 * they hand the resolver the source alone and never derive `sizes` themselves.
 */
final class GalleryCardImageSeamTest extends TestCase
{
    public function testGalleryItemsGoThroughTheResolver(): void
    {
        $resolver = new RecordingResolver();
        $html = $this->render('gallery', [
            'items' => [
                ['src' => '/a.jpg', 'alt' => 'A'],
                ['src' => '/b.jpg'],
            ],
        ], $resolver);

        $this->assertSame([['/a.jpg', null, null], ['/b.jpg', null, null]], $resolver->calls);
        $this->assertStringContainsString('src="/a.jpg?cdn"', $html);
        $this->assertStringContainsString('srcset="/a.jpg 800w"', $html);
        $this->assertStringContainsString('sizes="60vw"', $html);
    }

    public function testTheGalleryRadiusIsAVariablePerViewport(): void
    {
        $html = $this->render('gallery', [
            'items' => [['src' => '/a.jpg']],
            'borderRadius' => ['desktop' => ['top' => 12, 'right' => 12, 'bottom' => 12, 'left' => 12], 'tablet' => ['top' => 4]],
        ]);

        $this->assertStringContainsString(
            '--cb-kit-radius:12px 12px 12px 12px;--cb-kit-radius-t:4px 12px 12px 12px;',
            $html,
        );
    }

    public function testCardMediaGoesThroughTheResolver(): void
    {
        $resolver = new RecordingResolver();
        $html = $this->render('card', [
            'items' => [['src' => '/hero.jpg', 'title' => 'Hero']],
        ], $resolver);

        $this->assertSame([['/hero.jpg', null, null]], $resolver->calls);
        $this->assertStringContainsString('src="/hero.jpg?cdn"', $html);
        $this->assertStringContainsString('srcset="/hero.jpg 800w"', $html);
    }

    public function testACardButtonAndAGalleryLinkMayOpenInANewTab(): void
    {
        $card = $this->render('card', ['items' => [
            ['title' => 'A', 'url' => '/a', 'buttonText' => 'Go', 'newTab' => true],
            ['title' => 'B', 'url' => '/b', 'buttonText' => 'Go'],
        ]]);
        $gallery = $this->render('gallery', ['items' => [
            ['src' => '/a.jpg', 'alt' => 'A', 'url' => '/a', 'newTab' => true],
            ['src' => '/b.jpg', 'alt' => 'B', 'url' => '/b'],
        ]]);

        foreach ([$card, $gallery] as $html) {
            $this->assertSame(1, substr_count($html, 'target="_blank" rel="noopener noreferrer"'));
            $this->assertMatchesRegularExpression('#href="/a"\s*target="_blank"#', $html);
        }
    }

    #[DataProvider('imageBearingBlocks')]
    public function testPassthroughKeepsTodaysMarkup(string $block): void
    {
        $html = $this->render($block, ['items' => [['src' => '/a.jpg', 'title' => 'A']]]);

        $this->assertStringContainsString('src="/a.jpg"', $html);
        $this->assertStringNotContainsString('srcset', $html);
        $this->assertStringNotContainsString('sizes', $html);
    }

    /** @return iterable<string, array{string}> */
    public static function imageBearingBlocks(): iterable
    {
        yield 'gallery' => ['gallery'];
        yield 'card' => ['card'];
    }

    /** @param array<string, mixed> $data */
    public function testAtopThePageOnlyTheFirstRowLoadsAtOnce(): void
    {
        $items = array_map(static fn (int $i): array => ['src' => "/{$i}.jpg", 'title' => "T{$i}"], range(1, 5));

        foreach (['gallery', 'card'] as $block) {
            $html = $this->render($block, ['items' => $items, 'columns' => 2], null, true);
            $this->assertSame(2, substr_count($html, 'loading="eager"'), $block);
            $this->assertSame(3, substr_count($html, 'loading="lazy"'), $block);

            $html = $this->render($block, ['items' => $items, 'columns' => 2]);
            $this->assertSame(5, substr_count($html, 'loading="lazy"'), $block);
        }
    }

    public function testATopSliderLoadsItsFirstSlideAtOnce(): void
    {
        $items = [['src' => '/1.jpg'], ['src' => '/2.jpg'], ['src' => '/3.jpg']];
        $html = $this->render('gallery', ['items' => $items, 'layout' => 'slider'], null, true);

        $this->assertSame(1, substr_count($html, 'loading="eager"'));
    }

    private function render(string $block, array $data, ?ImageUrlResolverInterface $resolver = null, bool $lead = false): string
    {
        $loader = new FilesystemLoader();
        $loader->addPath(\dirname(__DIR__, 2) . '/templates', 'ContentBlocksKit');

        $env = new Environment($loader, ['strict_variables' => false]);
        // Kit views pass choice values through cb_kit_token() instead of
        // re-listing them inline; see ChoiceTokenExtension.
        $env->addExtension(new ChoiceTokenExtension());
        $env->addExtension(new RadiusExtension());
        $env->addExtension(new \ContentBlocks\Twig\LanguageExtension());
        $env->addExtension(new \Symfony\Bridge\Twig\Extension\TranslationExtension(new class () implements \Symfony\Contracts\Translation\TranslatorInterface {
            use \Symfony\Contracts\Translation\TranslatorTrait;
        }));
        $env->addExtension(new SafeContentExtension(RichTextSanitizerFactory::create()));
        $env->addExtension(new ColorToneExtension());
        $env->addExtension(new ImageExtension($resolver ?? new PassthroughImageUrlResolver()));
        // The gallery's slider arrows call the kit's icon helper; the grid
        // layout under test does not, but the function must still exist.
        $env->addFunction(new \Twig\TwigFunction('cb_kit_icon', static fn (string $name, int $size = 24): string => ''));

        return $env->render(
            "@ContentBlocksKit/block/{$block}/view.html.twig",
            ['data' => $data, 'block' => new BlockView(1, $block, $lead)],
        );
    }
}

final class RecordingResolver implements ImageUrlResolverInterface
{
    /** @var list<array{string, int|null, int|null}> */
    public array $calls = [];

    public function resolve(string $src, ?int $width = null, ?int $height = null): ResolvedImage
    {
        $this->calls[] = [$src, $width, $height];

        return new ResolvedImage($src . '?cdn', $src . ' 800w', '60vw');
    }
}
