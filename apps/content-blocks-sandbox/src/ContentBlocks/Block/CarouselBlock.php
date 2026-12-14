<?php

declare(strict_types=1);

namespace App\ContentBlocks\Block;

use ContentBlocks\BlockType\AbstractBlockType;
use ContentBlocks\BlockType\AsContentBlock;
use ContentBlocks\BlockType\BlockAssets;
use ContentBlocks\BlockType\BlockAssetsInterface;
use ContentBlocks\Form\Type\SliderOptionsType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;

/**
 * The sandbox's demo of a carousel inside a block: the core's slider on a
 * `[data-cb-slider]` container. Pinned by e2e/block-slider.spec.js
 */
#[AsContentBlock(priority: 35)]
final class CarouselBlock extends AbstractBlockType implements BlockAssetsInterface
{
    public function getType(): string
    {
        return 'carousel';
    }

    public function getLabel(): string
    {
        return 'Carrousel';
    }

    public function buildForm(FormBuilderInterface $builder, array $data): void
    {
        $builder
            ->add('slides', TextareaType::class, [
                'label' => 'Slides (une par ligne)',
                'required' => false,
            ])
            ->add('slider', SliderOptionsType::class, ['label' => 'Slider']);
    }

    public function getDefaultData(): array
    {
        return [
            'slides' => "Un\nDeux\nTrois\nQuatre",
            'slider' => ['perView' => ['desktop' => 2, 'tablet' => null, 'mobile' => 1]]
                + SliderOptionsType::DEFAULTS,
        ];
    }

    public function getViewTemplate(): ?string
    {
        return 'block/carousel.html.twig';
    }

    public function supportsPreviewHotReload(): bool
    {
        return true;
    }

    public function assets(array $data): BlockAssets
    {
        return new BlockAssets(modules: [BlockAssets::SLIDER]);
    }
}
