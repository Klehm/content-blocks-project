<?php

declare(strict_types=1);

namespace ContentBlocks\Tests\Form;

use ContentBlocks\BlockType\AbstractBlockType;
use ContentBlocks\Form\Extension\BlockFormExtensionCollection;
use ContentBlocks\Form\Extension\IconChoiceTypeExtension;
use ContentBlocks\Form\Extension\SidebarLayoutTypeExtension;
use ContentBlocks\Form\Type\BlockFormType;
use ContentBlocks\Form\Type\PaletteColorType;
use ContentBlocks\Form\Type\ResponsiveType;
use ContentBlocks\Icon\CoreUiIcons;
use ContentBlocks\Icon\UiIconRegistry;
use ContentBlocks\Palette\ColorPaletteRegistry;
use ContentBlocks\Twig\UiIconExtension;
use PHPUnit\Framework\TestCase;
use Symfony\Bridge\Twig\Extension\FormExtension;
use Symfony\Bridge\Twig\Extension\TranslationExtension;
use Symfony\Bridge\Twig\Form\TwigRendererEngine;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormRenderer;
use Symfony\Component\Form\Forms;
use Symfony\Contracts\Translation\TranslatorInterface;
use Symfony\Contracts\Translation\TranslatorTrait;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;
use Twig\RuntimeLoader\FactoryRuntimeLoader;

/**
 * The block sidebar rendered for real, with and without its Style tab.
 */
final class BlockSidebarRenderTest extends TestCase
{
    private \DOMXPath $dom;

    public function testTheStyleTabFollowsTheBlockFields(): void
    {
        $this->render(includeStyling: true);

        $this->assertSame(
            ['cb.block.tab.general', 'cb.block.tab.style'],
            $this->texts('//*[contains(@class, "cb-sidebar-tabs__tab")]'),
        );
        $this->assertNotEmpty($this->texts('//*[starts-with(@name, "content_block[styling]")]'));
    }

    public function testTextAlignmentIsOneRowWithViewportTabs(): void
    {
        $this->render(includeStyling: true);

        foreach (['desktop' => 'textAlign', 'tablet' => 'textAlignTablet', 'mobile' => 'textAlignMobile'] as $viewport => $name) {
            $this->assertCount(5, $this->texts(
                '//div[@data-viewport="' . $viewport . '"]//input[@name="content_block[styling][' . $name . ']"]',
            ), $name);
        }
    }

    public function testAResponsiveFieldIsOneRowWithAPanePerViewport(): void
    {
        $this->render(includeStyling: false, responsive: true);
        $row = '//div[contains(@class, "cb-responsive")]';

        $this->assertSame(['Width'], $this->texts($row . '/div[@class="cb-form-row__header"]/span'));
        $this->assertCount(3, $this->texts($row . '//button[@data-cb-viewport-tabs-target="tab"]'));
        foreach (['desktop', 'tablet', 'mobile'] as $viewport) {
            $pane = $row . '/div[@data-viewport="' . $viewport . '"]';
            $this->assertCount(1, $this->texts($pane . '//select[@name="content_block[width][' . $viewport . ']"]'));
            $this->assertCount($viewport === 'desktop' ? 0 : 1, $this->texts($pane . '[@hidden]'), $viewport);
        }
        $this->assertSame(
            ['cb.responsive.inherit'],
            $this->texts($row . '/div[@data-viewport="mobile"]//option[@value=""]'),
        );
    }

    /** Whether a block shows does not depend on the styling being offered. */
    public function testVisibilityIsAPanelWithOrWithoutTheStyleTab(): void
    {
        foreach ([true, false] as $styling) {
            $this->render(includeStyling: $styling);
            $panel = '//section[@data-cb-tab="' . (int) $styling . '"]//details[@data-cb-panel="cb.visibility.panel"]';

            $this->assertCount(3, $this->texts($panel . '//input[@name="content_block[_hiddenOn][]"]'));
            $this->assertCount(0, $this->texts($panel . '[@open]'));
        }
    }

    // `content_blocks.styling.block: false`
    public function testWithoutStylingTheBlockFieldsStandAlone(): void
    {
        $this->render(includeStyling: false);

        $this->assertSame([], $this->texts('//*[contains(@class, "cb-sidebar-tabs__tab")]'), 'no tab bar');
        $this->assertCount(1, $this->texts('//section[contains(@class, "cb-sidebar-tabs__panel")]'));
        $this->assertCount(1, $this->texts('//input[@name="content_block[title]"]'));
        $this->assertSame([], $this->texts('//*[starts-with(@name, "content_block[styling]")]'));
    }

    // `cb_fold` on fields with no panel, and inside a compound field.
    public function testNeighboursSharingAFoldAreOneGroupAsAFoldOrAPopover(): void
    {
        $this->render(includeStyling: false, folds: true);
        $names = fn (string $xpath): array => array_map(
            static fn (\DOMNode $n): string => $n instanceof \DOMElement ? $n->getAttribute('name') : '',
            iterator_to_array($this->dom->query($xpath . '//input[@name]') ?: []),
        );

        $pop = '//div[@data-cb-fold-popover][@data-cb-panel="Size"]';
        $this->assertSame(['content_block[width]', 'content_block[height]'], $names($pop));
        $this->assertSame(['Size'], $this->texts($pop . '/button/span[contains(@class, "cb-fold-pop__label")]'));
        $panel = $this->dom->query($pop . '/div[@popover]')?->item(0);
        $this->assertInstanceOf(\DOMElement::class, $panel);
        $this->assertSame('content_block_width_fold', $panel->getAttribute('id'));
        $this->assertCount(2, $this->texts($pop . '//button[@popovertarget="content_block_width_fold"]'));
        $this->assertCount(1, $this->texts($pop . '[@data-cb-tabs-target="fold"]'), 'cb-tabs fills its summary');

        $fold = '//details[contains(@class, "cb-panel--sub")][@data-cb-panel="More"]';
        $this->assertSame(['content_block[lead]', 'content_block[note]'], $names($fold));
        $this->assertCount(1, $this->texts($fold . '[@open]'), 'the first fold opens');
        // A field between two groups stays out of both.
        $this->assertSame([], $this->texts('//*[@data-cb-panel="Size" or @data-cb-panel="More"]//input[@name="content_block[caption]"]'));

        $inner = '//details[@data-cb-panel="Frame"]//details[contains(@class, "cb-panel--sub")][@data-cb-panel="Inner"]';
        $this->assertSame(['content_block[frame][inset]'], $names($inner));
        $this->assertCount(1, $this->texts('//details[@data-cb-panel="Frame"]//input[@name="content_block[frame][colour]"]'));
    }

    public function testWithoutAFoldTheFieldsRenderAsBefore(): void
    {
        $this->render(includeStyling: false);

        $this->assertSame([], $this->texts('//*[@data-cb-fold-popover] | //details[contains(@class, "cb-panel--sub")]'));
    }

    /**
     * @return list<string>
     */
    private function texts(string $xpath): array
    {
        $out = [];
        foreach ($this->dom->query($xpath) ?: [] as $node) {
            $out[] = trim($node->textContent);
        }

        return $out;
    }

    private function render(bool $includeStyling, bool $responsive = false, bool $folds = false): void
    {
        $blockType = new class ($responsive, $folds) extends AbstractBlockType {
            public function __construct(private readonly bool $responsive, private readonly bool $folds)
            {
            }

            public function getType(): string
            {
                return 'title';
            }

            public function getLabel(): string
            {
                return 'Title';
            }

            public function buildForm(FormBuilderInterface $builder, array $data): void
            {
                $builder->add('title', TextType::class, ['required' => false]);
                if ($this->folds) {
                    $size = ['required' => false, 'cb_fold' => 'Size', 'cb_fold_display' => 'popover'];
                    $builder
                        ->add('width', TextType::class, $size)
                        ->add('height', TextType::class, $size)
                        ->add('caption', TextType::class, ['required' => false])
                        ->add('lead', TextType::class, ['required' => false, 'cb_fold' => 'More'])
                        ->add('note', TextType::class, ['required' => false, 'cb_fold' => 'More'])
                        ->add('frame', FormType::class, ['required' => false, 'cb_panel' => 'Frame']);
                    $builder->get('frame')
                        ->add('colour', TextType::class, ['required' => false])
                        ->add('inset', TextType::class, ['required' => false, 'cb_fold' => 'Inner']);
                }
                if ($this->responsive) {
                    $builder->add('width', ResponsiveType::class, [
                        'entry_type' => ChoiceType::class,
                        'entry_options' => ['choices' => ['auto' => 'auto', 'full' => 'full']],
                    ]);
                }
            }

            public function getDefaultData(): array
            {
                return ['title' => ''];
            }
        };

        $form = Forms::createFormFactoryBuilder()
            ->addTypeExtension(new SidebarLayoutTypeExtension())
            ->addTypeExtension(new IconChoiceTypeExtension())
            ->addType(new BlockFormType(new BlockFormExtensionCollection()))
            ->addType(new PaletteColorType(new ColorPaletteRegistry([])))
            ->addType(new ResponsiveType())
            ->getFormFactory()
            ->create(BlockFormType::class, ['title' => ''], [
                'block_type' => $blockType,
                'block_data' => ['title' => ''],
                'include_styling' => $includeStyling,
            ]);

        // What the Live Component exposes to its template as `this`.
        $component = new class ($blockType) {
            /** @var list<string> */
            public array $refusal = [];
            public string $blockTypeLabel = 'Title';
            public object $block;

            public function __construct(public AbstractBlockType $blockType)
            {
                $this->block = (object) ['type' => $blockType->getType()];
            }
        };

        $root = \dirname(__DIR__, 2);
        $loader = new FilesystemLoader();
        $loader->addPath($root . '/templates', 'ContentBlocks');
        $loader->addPath($root . '/vendor/symfony/twig-bridge/Resources/views/Form');

        $twig = new Environment($loader, ['strict_variables' => true]);
        $twig->addExtension(new TranslationExtension(new class () implements TranslatorInterface {
            use TranslatorTrait;
        }));
        $twig->addExtension(new UiIconExtension(new UiIconRegistry([new CoreUiIcons()])));
        $engine = new TwigRendererEngine(['form_div_layout.html.twig'], $twig);
        $twig->addRuntimeLoader(new FactoryRuntimeLoader([
            FormRenderer::class => static fn (): FormRenderer => new FormRenderer($engine),
        ]));
        $twig->addExtension(new FormExtension());

        $html = $twig->render('@ContentBlocks/components/Block.html.twig', [
            'attributes' => '',
            'this' => $component,
            'form' => $form->createView(),
        ]);

        $document = new \DOMDocument();
        libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="UTF-8">' . $html);
        libxml_clear_errors();
        $this->dom = new \DOMXPath($document);
    }
}
