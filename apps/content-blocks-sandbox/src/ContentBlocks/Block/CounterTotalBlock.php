<?php

declare(strict_types=1);

namespace App\ContentBlocks\Block;

use ContentBlocks\BlockType\AbstractBlockType;
use ContentBlocks\BlockType\AsContentBlock;
use ContentBlocks\BlockType\PreviewDependentInterface;
use ContentBlocks\Entity\Block;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;

/**
 * The sandbox's demo of PreviewDependentInterface: the sum of the page's
 * counters, re-rendered when one changes. Pinned by preview-dependents.spec.js
 */
#[AsContentBlock(priority: 39)]
final class CounterTotalBlock extends AbstractBlockType implements PreviewDependentInterface
{
    public const TYPE = 'counter_total';

    public function getType(): string
    {
        return self::TYPE;
    }

    public function getLabel(): string
    {
        return 'Total des compteurs';
    }

    public function buildForm(FormBuilderInterface $builder, array $data): void
    {
        $builder->add('label', TextType::class, [
            'label' => 'Libellé',
            'required' => false,
            'data' => $data['label'] ?? '',
        ]);
    }

    public function getDefaultData(): array
    {
        return ['label' => ''];
    }

    public function getViewTemplate(): ?string
    {
        return 'block/counter_total.html.twig';
    }

    public function supportsPreviewHotReload(): bool
    {
        return true;
    }

    public function dependsOn(Block $block, Block $changed): bool
    {
        return $changed->getType() === 'counter';
    }
}
