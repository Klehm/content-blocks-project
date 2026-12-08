<?php

declare(strict_types=1);

namespace ContentBlocks\Kit\Block;

use ContentBlocks\BlockType\AsContentBlock;
use ContentBlocks\BlockType\BlockPurposeInterface;
use ContentBlocks\Form\Type\ImageUploadType;
use ContentBlocks\Form\Type\PaletteColorType;
use ContentBlocks\Kit\Icon\IconRegistry;
use ContentBlocks\Kit\Icon\InvalidSvgIconException;
use ContentBlocks\Kit\Icon\SvgIconRenderer;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\RangeType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;
use Symfony\Contracts\Translation\TranslatableInterface;

/**
 * A single icon from the resolved {@see IconRegistry}, or an SVG the editor
 * uploads (`custom_svg` option), in a palette color.
 *
 * @see docs/internals/kit.md#an-uploaded-icon-is-a-mask
 */
#[AsContentBlock(priority: 45, category: 'media')]
class IconBlock extends AbstractKitBlock implements BlockPurposeInterface
{
    /** The `name` standing for the file in `customIcon`. */
    private const CUSTOM = 'custom';

    /**
     * @param array<string, mixed>        $options
     * @param array<string, list<string>> $choiceOverrides
     * @param array<string, mixed>        $defaultOverrides
     */
    public function __construct(
        array $options = [],
        array $choiceOverrides = [],
        array $defaultOverrides = [],
        private readonly IconRegistry $icons = new IconRegistry(),
        private readonly ?SvgIconRenderer $customIcons = null,
    ) {
        parent::__construct($options, $choiceOverrides, $defaultOverrides);
    }

    public static function defaultOptions(): array
    {
        return ['custom_svg' => false];
    }

    public function getPurpose(): string
    {
        return 'A single pictogram, usually above a short title and text to illustrate a feature.';
    }

    public function getType(): string
    {
        return 'icon';
    }

    public function getLabel(): TranslatableInterface
    {
        return new TranslatableMessage('cb_kit.block.icon.label', [], 'content_blocks_kit');
    }

    public function getIcon(): ?string
    {
        return '<svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" '
            . 'stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round">'
            . '<path d="m12 2 3.09 6.26L22 9.27l-5 4.87 1.18 6.88L12 17.77l-6.18 3.25L7 14.14 2 9.27l6.91-1.01z"/></svg>';
    }

    public function buildForm(FormBuilderInterface $builder, array $data): void
    {
        // Still offered for a stored file once the option is switched off, or
        // the next save would lose it.
        $custom = $this->option('custom_svg') === true
            || (\is_string($data['customIcon'] ?? null) && $data['customIcon'] !== '');
        $names = $this->choices('name');
        $allowed = $this->choiceConstraint('name');
        if ($custom) {
            $names = array_diff($names, [self::CUSTOM]) + ['cb_kit.block.icon.custom' => self::CUSTOM];
            $allowed = new Assert\Choice(choices: [...array_values((array) $allowed->choices), self::CUSTOM]);
        }

        $builder
            ->add('name', ChoiceType::class, [
                'label' => 'cb_kit.block.icon.field.name',
                'translation_domain' => 'content_blocks_kit',
                'choices' => $names,
                // Icon names are their own labels; only `custom` is a key.
                'choice_translation_domain' => $custom ? 'content_blocks_kit' : false,
                'constraints' => [$allowed],
            ]);
        if ($custom) {
            $builder->add('customIcon', ImageUploadType::class, [
                'label' => 'cb_kit.block.icon.field.custom_icon',
                'help' => 'cb_kit.block.icon.help.custom_icon',
                'translation_domain' => 'content_blocks_kit',
                'accept' => '.svg,image/svg+xml',
                // Hidden fields bubble: the error would hold the whole save.
                'error_bubbling' => false,
                'row_attr' => ['data-cb-condition' => 'name:' . self::CUSTOM],
                'constraints' => [new Assert\Callback($this->validateCustomIcon(...))],
            ]);
        } else {
            // An open sidebar still posts the field after its file was removed.
            $builder->addEventListener(FormEvents::PRE_SUBMIT, static function (FormEvent $event): void {
                $posted = $event->getData();
                if (\is_array($posted)) {
                    unset($posted['customIcon']);
                    $event->setData($posted);
                }
            });
        }
        $builder
            ->add('color', PaletteColorType::class, [
                'label' => 'cb_kit.block.icon.field.color',
                'translation_domain' => 'content_blocks_kit',
                'required' => false,
            ])
            ->add('size', RangeType::class, [
                'label' => 'cb_kit.block.icon.field.size',
                'translation_domain' => 'content_blocks_kit',
                'required' => false,
                'empty_data' => '48',
                'attr' => ['min' => 16, 'max' => 128, 'step' => 4],
            ])
            ->add('align', ChoiceType::class, [
                'label' => 'cb_kit.block.field.align',
                'translation_domain' => 'content_blocks_kit',
                'choices' => $this->choices('align'),
                'constraints' => [$this->choiceConstraint('align')],
            ]);
    }

    private function validateCustomIcon(mixed $path, ExecutionContextInterface $context): void
    {
        $field = $context->getObject();
        $form = $field instanceof FormInterface ? $field->getParent() : null;
        if ($form?->get('name')->getData() !== self::CUSTOM) {
            return;
        }

        $error = null;
        if (!\is_string($path) || $path === '') {
            $error = 'required';
        } else {
            try {
                $this->customIcons?->assertStored($path);
            } catch (InvalidSvgIconException $e) {
                $error = $e->reason;
            }
        }
        if ($error !== null) {
            $context->buildViolation('cb_kit.block.icon.error.' . $error)
                ->setTranslationDomain('content_blocks_kit')
                ->addViolation();
        }
    }

    protected function choiceFields(): array
    {
        return [
            // From the registry, so a host's IconProviderInterface shows up
            // with no config. See kit.md#blocks-are-autonomous
            'name' => $this->icons->choices(),
            'align' => $this->alignChoices(),
        ];
    }

    protected function defaults(): array
    {
        return [
            'name' => 'star',
            'color' => '',
            'size' => 48,
            'align' => 'center',
        ] + ($this->option('custom_svg') === true ? ['customIcon' => ''] : []);
    }

    public function getViewTemplate(): ?string
    {
        return '@ContentBlocksKit/block/icon/view.html.twig';
    }

    public function supportsPreviewHotReload(): bool
    {
        return true;
    }
}
