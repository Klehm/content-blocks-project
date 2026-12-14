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
use PHPUnit\Framework\TestCase;
use Symfony\Bridge\Twig\Extension\TranslationExtension;
use Symfony\Contracts\Translation\TranslatorInterface;
use Symfony\Contracts\Translation\TranslatorTrait;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;

/**
 * Renders the image view template to guard its horizontal alignment.
 *
 * Regression guard: the display width used to be applied as `max-width` on the
 * <figure>, which then sat at the column's left edge — so the alignment classes
 * (`align-items` on the figure) had nothing to move and left/center/right all
 * looked identical. The width now caps the <img> instead, keeping the figure a
 * full-width flex column so the alignment class actually positions the image.
 */
final class ImageViewTest extends TestCase
{
    public function testAlignmentClassMirrorsTheStoredValue(): void
    {
        $this->assertStringContainsString('cb-kit-image--start', $this->render(['align' => 'start']));
        $this->assertStringContainsString('cb-kit-image--center', $this->render(['align' => 'center']));
        $this->assertStringContainsString('cb-kit-image--end', $this->render(['align' => 'end']));
    }

    public function testAnAlignmentTheKitDoesNotCodeStillReachesTheClass(): void
    {
        // No longer a membership test: `align` is a class suffix, so a value
        // added through `content_blocks_kit.blocks.image.choices` has to render
        // for the host's CSS to have anything to hook onto.
        $this->assertStringContainsString('cb-kit-image--baseline', $this->render(['align' => 'baseline']));
    }

    public function testAMalformedAlignmentFallsBackToCenter(): void
    {
        // What the old whitelist was really guarding: a value carrying a space
        // would silently become a second class on the figure.
        $html = $this->render(['align' => 'bogus start']);

        $this->assertStringContainsString('cb-kit-image--center', $html);
        $this->assertStringNotContainsString('bogus', $html);
    }

    /**
     * The whole point of the fix: the width lives on the <img>, never on the
     * <figure>, so the figure can stay full-width and align its child.
     */
    public function testWidthCapsTheImageNotTheFigure(): void
    {
        $html = $this->render(['size' => 'md', 'align' => 'end']);

        // <img> carries the display width...
        $this->assertMatchesRegularExpression('/<img[^>]*style="[^"]*width:800px/', $html);
        // ...and the <figure> carries no inline style at all.
        $this->assertMatchesRegularExpression('/<figure class="cb-kit-image cb-kit-image--end cb-kit-image--size-md">/', $html);
        $this->assertDoesNotMatchRegularExpression('/<figure[^>]*style=/', $html);
    }

    public function testCustomWidthCapsTheImage(): void
    {
        $html = $this->render(['size' => 'custom', 'customWidth' => 512, 'align' => 'start']);

        $this->assertMatchesRegularExpression('/<img[^>]*style="[^"]*width:512px/', $html);
        $this->assertDoesNotMatchRegularExpression('/<figure[^>]*style=/', $html);
    }

    /**
     * With the default (passthrough) resolver the markup is what it always was:
     * the stored src, and not a trace of the seam — no `srcset`, no `sizes`.
     */
    public function testPassthroughResolverLeavesTheMarkupUntouched(): void
    {
        $html = $this->render(['size' => 'md']);

        $this->assertStringContainsString('src="https://example.test/photo.jpg"', $html);
        $this->assertStringNotContainsString('srcset', $html);
        $this->assertStringNotContainsString('sizes', $html);
    }

    /**
     * A host that wires a resolver gets responsive candidates out of the same
     * template — and the resolver is handed the display box the view computed,
     * which is the whole reason the seam takes a width/height at all.
     */
    public function testWiredResolverEmitsSrcsetAndReceivesTheDisplayBox(): void
    {
        $resolver = new class () implements ImageUrlResolverInterface {
            /** @var list<array{string, int|null, int|null}> */
            public array $calls = [];

            public function resolve(string $src, ?int $width = null, ?int $height = null): ResolvedImage
            {
                $this->calls[] = [$src, $width, $height];

                return new ResolvedImage($src . '?w=' . $width, $src . '?w=400 400w, ' . $src . '?w=800 800w');
            }
        };

        $html = $this->render(['size' => 'custom', 'customWidth' => 800, 'customHeightAuto' => false, 'customHeight' => 300], $resolver);

        $this->assertSame([['https://example.test/photo.jpg', 800, 300]], $resolver->calls);
        $this->assertStringContainsString('src="https://example.test/photo.jpg?w=800"', $html);
        $this->assertStringContainsString('srcset="https://example.test/photo.jpg?w=400 400w, https://example.test/photo.jpg?w=800 800w"', $html);
    }

    /**
     * A `srcset` with no `sizes` is read as 100vw, so a browser would pick the
     * widest candidate for a box that may be a third of the viewport. When the
     * resolver stays silent, the view derives `sizes` from the width it just
     * pinned on the <img>.
     */
    public function testSizesIsDerivedFromTheDisplayWidthWhenTheResolverOmitsIt(): void
    {
        $html = $this->render(['size' => 'lg'], $this->srcsetOnlyResolver());

        $this->assertStringContainsString('sizes="(max-width: 1200px) 100vw, 1200px"', $html);
    }

    /** A resolver that does supply `sizes` is never second-guessed. */
    public function testResolverSizesWins(): void
    {
        $resolver = new class () implements ImageUrlResolverInterface {
            public function resolve(string $src, ?int $width = null, ?int $height = null): ResolvedImage
            {
                return new ResolvedImage($src, $src . ' 800w', '50vw');
            }
        };

        $html = $this->render(['size' => 'lg'], $resolver);

        $this->assertStringContainsString('sizes="50vw"', $html);
        $this->assertStringNotContainsString('100vw', $html);
    }

    /**
     * `full` has no pinned width — the image is fluid. Nothing truthful can be
     * derived, so the view emits no `sizes` and leaves the default to the
     * browser rather than inventing a wrong one.
     */
    public function testNoSizesIsDerivedForAFluidImage(): void
    {
        $html = $this->render(['size' => 'full'], $this->srcsetOnlyResolver());

        $this->assertStringContainsString('srcset=', $html);
        $this->assertStringNotContainsString('sizes=', $html);
    }

    public function testFullWidthIsMarkedForTheFillRule(): void
    {
        $html = $this->render(['size' => 'full']);

        $this->assertStringContainsString('cb-kit-image--size-full', $html);
        $this->assertStringNotContainsString(' width="', $html);
    }

    public function testARatioShapesTheImageAndItsFit(): void
    {
        $html = $this->render(['size' => 'full', 'ratio' => '16-9', 'fit' => 'contain']);

        $this->assertStringContainsString('aspect-ratio:16 / 9;object-fit:contain;', $html);
        $this->assertStringContainsString('cb-kit-image--ratio-16-9', $html);
    }

    public function testAutoRatioAddsNothing(): void
    {
        $html = $this->render(['size' => 'md', 'ratio' => 'auto']);

        $this->assertStringNotContainsString('aspect-ratio', $html);
        $this->assertStringNotContainsString('--ratio-', $html);
    }

    /** A fixed custom height already pins the box. */
    public function testAFixedHeightWinsOverTheRatio(): void
    {
        $html = $this->render([
            'size' => 'custom', 'customWidth' => 600, 'customHeightAuto' => false,
            'customHeight' => 200, 'ratio' => '1-1',
        ]);

        $this->assertStringContainsString('height:200px', $html);
        $this->assertStringNotContainsString('aspect-ratio', $html);
    }

    public function testAHeightPerViewportGoesThroughVariables(): void
    {
        $html = $this->render([
            'size' => 'custom', 'customWidth' => 600, 'customHeightAuto' => false,
            'customHeight' => 500, 'customHeightMobile' => 240, 'fit' => 'contain',
        ]);

        // Inline `height` would beat the media queries of kit.css.
        $this->assertStringNotContainsString('height:500px', $html);
        $this->assertStringContainsString('cb-kit-image__img--vp-height', $html);
        $this->assertStringContainsString('--cb-kit-img-h:500px;--cb-kit-img-h-m:240px;object-fit:contain;', $html);
        $this->assertStringNotContainsString('--cb-kit-img-h-t', $html);
        $this->assertStringContainsString('height="500"', $html);
    }

    // A banner: edge to edge, a height per viewport.
    public function testAFullImageTakesAFixedHeight(): void
    {
        $html = $this->render([
            'size' => 'full', 'customHeightAuto' => false,
            'customHeight' => 335, 'customHeightMobile' => 190,
        ]);

        $this->assertStringContainsString('cb-kit-image--size-full', $html);
        $this->assertStringContainsString(
            'style="--cb-kit-img-h:335px;--cb-kit-img-h-m:190px;object-fit:cover;"',
            $html,
        );
        $this->assertStringNotContainsString('width:', $html);
    }

    public function testAFullImageKeepsItsAutoHeightByDefault(): void
    {
        $html = $this->render(['size' => 'full', 'customHeight' => 335]);

        $this->assertStringNotContainsString('cb-kit-img-h', $html);
        $this->assertStringNotContainsString('height:335px', $html);
    }

    public function testATabletHeightAloneKeepsTheFit(): void
    {
        $html = $this->render([
            'size' => 'custom', 'customWidth' => 600, 'customHeightAuto' => false,
            'customHeight' => 500, 'customHeightTablet' => 300, 'fit' => 'contain',
        ]);

        $this->assertStringContainsString('cb-kit-image__img--vp-height', $html);
        $this->assertStringContainsString(
            'style="width:600px;--cb-kit-img-h:500px;--cb-kit-img-h-t:300px;object-fit:contain;"',
            $html,
        );
    }

    public function testHeightsPerViewportNeedAFixedHeightAbove(): void
    {
        $auto = $this->render([
            'size' => 'custom', 'customHeightAuto' => true, 'customHeightTablet' => 300,
        ]);
        $preset = $this->render(['size' => 'md', 'customHeightMobile' => 300]);

        foreach ([$auto, $preset] as $html) {
            $this->assertStringNotContainsString('--cb-kit-img-h', $html);
            $this->assertStringNotContainsString('vp-height', $html);
        }
    }

    public function testAHeightPerViewportIsANumber(): void
    {
        $html = $this->render([
            'size' => 'custom', 'customHeightAuto' => false, 'customHeight' => 500,
            'customHeightTablet' => '300px;color:red',
        ]);

        $this->assertStringNotContainsString('color:red', $html);
    }

    public function testALinkMayOpenInANewTab(): void
    {
        $blank = $this->render(['url' => '/shop', 'alt' => 'Shop', 'newTab' => true]);
        $same = $this->render(['url' => '/shop', 'alt' => 'Shop']);

        $this->assertStringContainsString('<a href="/shop" target="_blank" rel="noopener noreferrer">', $blank);
        $this->assertStringNotContainsString('target=', $same);
    }

    /** The value lands in a style attribute: only `W-H` digits pass. */
    public function testAMalformedRatioIsIgnored(): void
    {
        $html = $this->render(['size' => 'full', 'ratio' => '16-9;color:red']);

        $this->assertStringNotContainsString('aspect-ratio', $html);
        $this->assertStringNotContainsString('color:red', $html);
    }

    // An image is a link's only content: without alt text the link had no
    // accessible name.
    public function testALinkedImageWithoutAltIsNamedByItsCaption(): void
    {
        $html = $this->render(['src' => '/a.jpg', 'url' => '/shop', 'caption' => 'Our shop']);

        $this->assertStringContainsString('<a href="/shop" aria-label="Our shop">', $html);
    }

    public function testALinkedImageWithoutAltOrCaptionIsNamedByItsTarget(): void
    {
        $html = $this->render(['src' => '/a.jpg', 'url' => '/shop']);

        $this->assertMatchesRegularExpression('/<a href="\/shop" aria-label="[^"]+">/', $html);
    }

    public function testAltTextNamesTheLinkOnItsOwn(): void
    {
        $html = $this->render(['src' => '/a.jpg', 'url' => '/shop', 'alt' => 'Shop front']);

        $this->assertStringContainsString('<a href="/shop">', $html);
        $this->assertStringContainsString('alt="Shop front"', $html);
    }

    public function testARadiusStoredBeforeViewportsRendersAsItDid(): void
    {
        $html = $this->render(['size' => 'full', 'borderRadius' => ['top' => 18, 'right' => 18, 'bottom' => 18, 'left' => 18]]);

        $this->assertStringContainsString('style="border-radius:18px 18px 18px 18px;"', $html);
        $this->assertStringNotContainsString('vp-radius', $html);
    }

    public function testADesktopOnlyRadiusStaysAPlainProperty(): void
    {
        $html = $this->render(['size' => 'full', 'borderRadius' => ['desktop' => ['top' => 18]]]);

        $this->assertStringContainsString('style="border-radius:18px 0px 0px 0px;"', $html);
    }

    public function testARadiusPerViewportGoesThroughVariables(): void
    {
        $html = $this->render(['size' => 'full', 'borderRadius' => [
            'desktop' => ['top' => 18, 'right' => 18, 'bottom' => 18, 'left' => 18],
            'mobile' => ['top' => 0, 'right' => 0, 'bottom' => 0, 'left' => 0],
        ]]);

        $this->assertStringContainsString('cb-kit-image__img--vp-radius', $html);
        $this->assertStringContainsString(
            '--cb-kit-img-r:18px 18px 18px 18px;--cb-kit-img-r-m:0px 0px 0px 0px;',
            $html,
        );
        $this->assertStringNotContainsString('border-radius:', $html);
    }

    private function srcsetOnlyResolver(): ImageUrlResolverInterface
    {
        return new class () implements ImageUrlResolverInterface {
            public function resolve(string $src, ?int $width = null, ?int $height = null): ResolvedImage
            {
                return new ResolvedImage($src, $src . ' 800w');
            }
        };
    }

    /** @param array<string, mixed> $data */
    public function testAnImageLoadsLazilyByDefault(): void
    {
        $html = $this->render(['size' => 'md']);

        $this->assertStringContainsString('loading="lazy"', $html);
        $this->assertStringNotContainsString('fetchpriority', $html);
    }

    public function testAtopThePageAnImageLoadsAtOnceAndFirst(): void
    {
        $html = $this->render(['size' => 'md'], null, new BlockView(1, 'image', true));

        $this->assertStringContainsString('fetchpriority="high" loading="eager"', $html);
    }

    public function testAFluidImageTakesTheFileSizeTheResolverKnows(): void
    {
        $html = $this->render(['size' => 'full'], $this->sized(1600, 900));

        $this->assertMatchesRegularExpression('/<img[^>]* width="1600" height="900"/', $html);
    }

    public function testAPresetWidthGetsTheHeightOfTheFileRatio(): void
    {
        $html = $this->render(['size' => 'md'], $this->sized(1600, 900));

        $this->assertMatchesRegularExpression('/<img[^>]* width="800" height="450"/', $html);
    }

    public function testARatioAlreadyReservesTheBox(): void
    {
        $html = $this->render(['size' => 'md', 'ratio' => '1-1'], $this->sized(1600, 900));

        $this->assertMatchesRegularExpression('/<img[^>]* width="800"[^>]*style=/', $html);
        $this->assertStringNotContainsString('height="', $html);
    }

    private function sized(int $width, int $height): ImageUrlResolverInterface
    {
        return new class ($width, $height) implements ImageUrlResolverInterface {
            public function __construct(private readonly int $w, private readonly int $h)
            {
            }

            public function resolve(string $src, ?int $width = null, ?int $height = null): ResolvedImage
            {
                return new ResolvedImage($src, width: $this->w, height: $this->h);
            }
        };
    }

    private function render(array $data, ?ImageUrlResolverInterface $resolver = null, ?BlockView $block = null): string
    {
        $data += ['src' => 'https://example.test/photo.jpg'];

        return $this->makeTwig($resolver)->render(
            '@ContentBlocksKit/block/image/view.html.twig',
            ['data' => $data, 'block' => $block],
        );
    }

    private function makeTwig(?ImageUrlResolverInterface $resolver = null): Environment
    {
        $loader = new FilesystemLoader();
        $loader->addPath(\dirname(__DIR__, 2) . '/templates', 'ContentBlocksKit');

        $env = new Environment($loader, ['strict_variables' => false]);
        // Kit views pass choice values through cb_kit_token() instead of
        // re-listing them inline; see ChoiceTokenExtension.
        $env->addExtension(new ChoiceTokenExtension());
        $env->addExtension(new RadiusExtension());
        $env->addExtension(new \ContentBlocks\Twig\LanguageExtension());
        $env->addExtension(new SafeContentExtension(RichTextSanitizerFactory::create()));
        $env->addExtension(new ColorToneExtension());
        $env->addExtension(new TranslationExtension($this->makeTranslator()));
        $env->addExtension(new ImageExtension($resolver ?? new PassthroughImageUrlResolver()));

        return $env;
    }

    private function makeTranslator(): TranslatorInterface
    {
        return new class () implements TranslatorInterface {
            use TranslatorTrait;
        };
    }
}
