<?php

declare(strict_types=1);

namespace App\ContentBlocks\Block;

use ContentBlocks\BlockType\AbstractBlockType;
use ContentBlocks\BlockType\AsContentBlock;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\FormBuilderInterface;

/**
 * The sandbox's demo of RenderCacheTags: another page's title and published
 * revision, cached until that page is published. Pinned by render-cache.spec.js
 */
#[AsContentBlock(priority: 37)]
final class PageTeaserBlock extends AbstractBlockType
{
    public const TYPE = 'page_teaser';

    public function getType(): string
    {
        return self::TYPE;
    }

    public function getLabel(): string
    {
        return 'Aperçu d’une page';
    }

    public function buildForm(FormBuilderInterface $builder, array $data): void
    {
        $builder->add('pageId', IntegerType::class, [
            'label' => 'Page (id)',
            'required' => false,
            'data' => $data['pageId'] ?? null,
        ]);
    }

    public function getDefaultData(): array
    {
        return ['pageId' => null];
    }

    public function getViewTemplate(): ?string
    {
        return 'block/page_teaser.html.twig';
    }

    public function supportsPreviewHotReload(): bool
    {
        return true;
    }
}
