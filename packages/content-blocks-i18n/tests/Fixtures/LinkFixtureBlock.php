<?php

declare(strict_types=1);

namespace ContentBlocks\I18n\Tests\Fixtures;

use ContentBlocks\BlockType\AbstractBlockType;
use ContentBlocks\Form\Type\LinkType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;

/**
 * A tagged link and a tagged label, the shape of the kit's `button` block.
 */
final class LinkFixtureBlock extends AbstractBlockType
{
    public function getType(): string
    {
        return 'link_fixture';
    }

    public function getLabel(): string
    {
        return 'Link fixture';
    }

    public function buildForm(FormBuilderInterface $builder, array $data): void
    {
        $builder
            ->add('url', LinkType::class, ['required' => false, 'cb_translatable' => true])
            ->add('text', TextType::class, ['required' => false, 'cb_translatable' => true]);
    }

    public function getDefaultData(): array
    {
        return ['url' => '', 'text' => ''];
    }
}
