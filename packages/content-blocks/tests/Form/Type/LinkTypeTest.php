<?php

declare(strict_types=1);

namespace ContentBlocks\Tests\Form\Type;

use ContentBlocks\Form\Type\LinkType;
use ContentBlocks\Link\LinkProviderRegistry;
use ContentBlocks\Link\LinkResolver;
use ContentBlocks\Tests\Link\FakeLinkProvider;
use Symfony\Component\Form\PreloadedExtension;
use Symfony\Component\Form\Test\TypeTestCase;

final class LinkTypeTest extends TypeTestCase
{
    private ?LinkProviderRegistry $providers = null;

    protected function getExtensions(): array
    {
        $this->providers ??= new LinkProviderRegistry([new FakeLinkProvider()]);

        return [new PreloadedExtension([
            new LinkType($this->providers, new LinkResolver($this->providers)),
        ], [])];
    }

    public function testATypedUrlIsStoredAsTyped(): void
    {
        $form = $this->factory->create(LinkType::class);

        $form->submit('/contact');

        $this->assertTrue($form->isValid());
        $this->assertSame('/contact', $form->getData());
    }

    public function testAReferenceToAnExistingTargetIsStored(): void
    {
        $form = $this->factory->create(LinkType::class);

        $form->submit('cb-link:page:42#team');

        $this->assertTrue($form->isValid());
        $this->assertSame('cb-link:page:42#team', $form->getData());
    }

    public function testAReferenceToAMissingTargetIsRefused(): void
    {
        $form = $this->factory->create(LinkType::class);

        $form->submit('cb-link:page:99');

        $this->assertFalse($form->isValid());
        $this->assertSame('cb.link.not_found', $form->getErrors()[0]->getMessageTemplate());
    }

    public function testAReferenceToAnUnknownProviderOrMalformedIsRefused(): void
    {
        foreach (['cb-link:product:1', 'cb-link:Page:1'] as $value) {
            $form = $this->factory->create(LinkType::class);
            $form->submit($value);

            $this->assertSame('cb.link.invalid', $form->getErrors()[0]->getMessageTemplate(), $value);
        }
    }

    public function testThePickedTargetIsShownAsAChip(): void
    {
        $view = $this->factory->create(LinkType::class, 'cb-link:page:42#team')->createView();

        $this->assertTrue($view->vars['link_enabled']);
        $this->assertSame('text', $view->vars['type']);
        $this->assertContains('cb_link', $view->vars['block_prefixes']);
        $this->assertContains('url', $view->vars['block_prefixes']);
        $this->assertSame([
            'label' => 'About',
            'url' => '/about#team',
            'provider' => 'Pages',
            'broken' => false,
        ], $view->vars['link']);
    }

    public function testATargetGoneSinceIsShownBroken(): void
    {
        $view = $this->factory->create(LinkType::class, 'cb-link:page:99')->createView();

        $this->assertTrue($view->vars['link']['broken']);
        $this->assertNull($view->vars['link']['url']);
    }

    public function testATypedUrlHasNoChip(): void
    {
        $this->assertNull($this->factory->create(LinkType::class, '/a')->createView()->vars['link']);
    }

    public function testWithoutAProviderItIsAPlainUrlField(): void
    {
        $this->providers = new LinkProviderRegistry();
        $this->setUp();

        $this->assertFalse($this->factory->create(LinkType::class)->createView()->vars['link_enabled']);
    }
}
