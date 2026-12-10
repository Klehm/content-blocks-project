<?php

declare(strict_types=1);

namespace App\ContentBlocks\Block;

use ContentBlocks\BlockType\AbstractBlockType;
use ContentBlocks\BlockType\AsContentBlock;
use ContentBlocks\BlockType\UncachedBlockInterface;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;

/**
 * The sandbox's demo of UncachedBlockInterface: a greeting for whoever reads
 * the page (the `cb_e2e_visitor` cookie). Pinned by render-cache.spec.js
 */
#[AsContentBlock(priority: 38)]
final class VisitorBlock extends AbstractBlockType implements UncachedBlockInterface
{
    public const TYPE = 'visitor';

    public function getType(): string
    {
        return self::TYPE;
    }

    public function getLabel(): string
    {
        return 'Accueil du visiteur';
    }

    public function buildForm(FormBuilderInterface $builder, array $data): void
    {
        $builder->add('greeting', TextType::class, [
            'label' => 'Salutation',
            'required' => false,
            'data' => $data['greeting'] ?? 'Bonjour',
        ]);
    }

    public function getDefaultData(): array
    {
        return ['greeting' => 'Bonjour'];
    }

    public function getViewTemplate(): ?string
    {
        return 'block/visitor.html.twig';
    }

    public function supportsPreviewHotReload(): bool
    {
        return true;
    }
}
