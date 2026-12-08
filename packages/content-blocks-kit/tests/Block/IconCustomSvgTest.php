<?php

declare(strict_types=1);

namespace ContentBlocks\Kit\Tests\Block;

use ContentBlocks\Form\Extension\BlockFormExtensionCollection;
use ContentBlocks\Form\Type\BlockFormType;
use ContentBlocks\Form\Type\PaletteColorType;
use ContentBlocks\Kit\Block\IconBlock;
use ContentBlocks\Kit\Icon\IconProviderInterface;
use ContentBlocks\Kit\Icon\IconRegistry;
use ContentBlocks\Kit\Icon\SvgIconRenderer;
use ContentBlocks\Kit\Tests\Icon\ArrayFileStorage;
use ContentBlocks\Kit\Twig\ChoiceTokenExtension;
use ContentBlocks\Kit\Twig\IconExtension;
use ContentBlocks\Palette\ColorPaletteRegistry;
use ContentBlocks\Rendering\RenderContext;
use ContentBlocks\Twig\ColorToneExtension;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Bridge\Twig\Extension\TranslationExtension;
use Symfony\Component\Form\Extension\Validator\ValidatorExtension;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\Forms;
use Symfony\Component\Form\PreloadedExtension;
use Symfony\Component\Validator\Validation;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;

/** The icon block's `custom_svg` option, from the form to the page. */
final class IconCustomSvgTest extends TestCase
{
    private const STORED = ['name' => 'custom', 'customIcon' => '/u/ok.svg'];

    private const ON = ['custom_svg' => true];

    public function testOffByDefaultThereIsNeitherChoiceNorField(): void
    {
        $form = $this->form([], ['name' => 'star', 'customIcon' => null]);

        $this->assertFalse($form->has('customIcon'));
        $this->assertNotContains('custom', $form->get('name')->getConfig()->getOption('choices'));
        $this->assertArrayNotHasKey('customIcon', (new IconBlock())->getDefaultData());
    }

    public function testAStoredFileIsKeptOnceTheOptionIsOff(): void
    {
        $form = $this->form([], self::STORED);
        $form->submit(self::STORED + ['size' => '64', 'align' => 'center']);

        $this->assertTrue($form->isValid(), (string) $form->getErrors(true));
        $this->assertSame('/u/ok.svg', $form->getData()['customIcon']);
        $this->assertSame('custom', $form->getData()['name']);
    }

    // The sidebar left open after *Remove* posts a field the form lost.
    public function testAPostedFieldTheFormNoLongerHasIsIgnored(): void
    {
        $form = $this->form([], ['name' => 'star', 'customIcon' => null]);
        $form->submit(['name' => 'heart', 'customIcon' => '', 'size' => '48', 'align' => 'center']);

        $this->assertTrue($form->isValid(), (string) $form->getErrors(true));
    }

    public function testRestrictedNamesStillOfferTheFile(): void
    {
        $form = $this->form(self::ON, [], ['name' => ['star']]);

        $this->assertSame(['star', 'custom'], array_values($form->get('name')->getConfig()->getOption('choices')));
    }

    public function testTheUploadReplacesAProviderIconOfTheSameName(): void
    {
        $form = $this->form(self::ON, [], [], self::registryWithCustom());

        $this->assertSame(
            ['cb_kit.block.icon.custom' => 'custom'],
            array_intersect($form->get('name')->getConfig()->getOption('choices'), ['custom']),
        );
    }

    /** @return iterable<string, array{string, string, string|null}> */
    public static function submissions(): iterable
    {
        yield 'usable' => ['custom', '/u/ok.svg', null];
        yield 'no file' => ['custom', '', 'required'];
        yield 'empty file' => ['custom', '/u/empty.svg', 'invalid'];
        yield 'not in the storage' => ['custom', 'https://example.com/a.svg', 'invalid'];
        yield 'style sheet' => ['custom', '/u/css.svg', 'stylesheet'];
        yield 'another icon chosen' => ['star', '/u/empty.svg', null];
    }

    #[DataProvider('submissions')]
    public function testTheFileIsCheckedOnlyWhenItIsTheIcon(string $name, string $path, ?string $error): void
    {
        $form = $this->form(self::ON);
        $form->submit(['name' => $name, 'customIcon' => $path, 'size' => '48', 'align' => 'center']);

        $errors = [];
        foreach ($form->get('customIcon')->getErrors() as $formError) {
            $errors[] = $formError->getMessage();
        }
        $this->assertSame($error === null ? [] : ['cb_kit.block.icon.error.' . $error], $errors);
        $this->assertSame($error === null, $form->isValid(), (string) $form->getErrors(true));
    }

    public function testTheViewDrawsTheFileInTheBlockColor(): void
    {
        $html = $this->render(self::STORED + ['color' => '#eb0540', 'align' => 'end', 'size' => 64]);

        $this->assertStringContainsString('cb-kit-icon--end" style="color: ', $html);
        $this->assertStringContainsString('<svg width="64" height="64"', $html);
        $this->assertStringContainsString('fill="currentColor" mask=', $html);
    }

    // A star nobody chose would be false content; the editor is told instead.
    public function testAMissingFileDrawsNothingOnThePage(): void
    {
        foreach (['/u/gone.svg', ''] as $path) {
            $data = ['name' => 'custom', 'customIcon' => $path];

            $this->assertSame('', trim($this->render($data)));
            $this->assertStringContainsString('cb-kit-muted', $this->render($data, RenderContext::forPreview()));
        }
    }

    public function testAProviderIconNamedCustomKeepsDrawing(): void
    {
        $this->assertStringContainsString('M1 2', $this->render(['name' => 'custom'], null, self::registryWithCustom()));
    }

    private static function registryWithCustom(): IconRegistry
    {
        return new IconRegistry([new class () implements IconProviderInterface {
            public function icons(): array
            {
                return ['custom' => '<path d="M1 2"/>'];
            }
        }]);
    }

    private static function renderer(): SvgIconRenderer
    {
        return new SvgIconRenderer(new ArrayFileStorage([
            '/u/ok.svg' => '<svg viewBox="0 0 9 9"><path d="M0 0h9"/></svg>',
            '/u/empty.svg' => '',
            '/u/css.svg' => '<svg viewBox="0 0 9 9"><style>.a{fill:none}</style><path class="a" d="M0 0h9"/></svg>',
        ]));
    }

    /**
     * @param array<string, mixed>        $options
     * @param array<string, mixed>        $data
     * @param array<string, list<string>> $choices
     */
    private function form(
        array $options,
        array $data = [],
        array $choices = [],
        IconRegistry $icons = new IconRegistry(),
    ): FormInterface {
        $block = new IconBlock($options, $choices, [], $icons, self::renderer());
        $data += $block->getDefaultData();

        return Forms::createFormFactoryBuilder()
            ->addExtension(new ValidatorExtension(Validation::createValidator()))
            ->addExtension(new PreloadedExtension([
                new BlockFormType(new BlockFormExtensionCollection()),
                new PaletteColorType(new ColorPaletteRegistry([])),
            ], []))
            ->getFormFactory()
            ->create(BlockFormType::class, $data, ['block_type' => $block, 'block_data' => $data]);
    }

    /** @param array<string, mixed> $data */
    private function render(array $data, ?RenderContext $context = null, IconRegistry $icons = new IconRegistry()): string
    {
        $loader = new FilesystemLoader();
        $loader->addPath(\dirname(__DIR__, 2) . '/templates', 'ContentBlocksKit');
        $env = new Environment($loader, ['strict_variables' => true]);
        $env->addExtension(new ChoiceTokenExtension());
        $env->addExtension(new ColorToneExtension());
        $env->addExtension(new TranslationExtension());
        $env->addExtension(new IconExtension($icons, self::renderer()));

        return $env->render('@ContentBlocksKit/block/icon/view.html.twig', ['data' => $data, 'context' => $context]);
    }
}
