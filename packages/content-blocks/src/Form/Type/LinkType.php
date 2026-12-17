<?php

declare(strict_types=1);

namespace ContentBlocks\Form\Type;

use ContentBlocks\Link\LinkContext;
use ContentBlocks\Link\LinkProviderRegistry;
use ContentBlocks\Link\LinkReference;
use ContentBlocks\Link\LinkResolver;
use ContentBlocks\Rendering\RenderMode;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\UrlType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * A URL, or a reference to a host's page picked from suggestions
 * (`cb-link:page:42`), driven by `cb-link`. A plain URL field without one.
 *
 * @see docs/guide/links.md
 */
final class LinkType extends AbstractType
{
    public function __construct(
        private readonly LinkProviderRegistry $providers = new LinkProviderRegistry(),
        private readonly LinkResolver $resolver = new LinkResolver(),
        private readonly ?RequestStack $requestStack = null,
        private readonly ?TranslatorInterface $translator = null,
    ) {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->addEventListener(FormEvents::POST_SUBMIT, $this->validateReference(...));
    }

    public function buildView(FormView $view, FormInterface $form, array $options): void
    {
        $view->vars['type'] = 'text';
        $view->vars['attr']['inputmode'] = 'url';
        $view->vars['attr']['autocomplete'] = 'off';
        $view->vars['link_enabled'] = !$this->providers->isEmpty();
        $view->vars['link'] = null;

        $reference = LinkReference::parse($view->vars['value'] ?? null);
        if ($reference === null) {
            return;
        }
        $resolved = $this->resolver->resolveOne($reference, $this->context());
        $provider = $this->providers->get($reference->provider);
        $view->vars['link'] = [
            'label' => $resolved->label ?? $reference->id,
            'url' => $resolved !== null ? $reference->url($resolved->url) : null,
            'provider' => $provider !== null ? $this->text($provider->getLabel()) : $reference->provider,
            'broken' => $resolved === null,
        ];
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'default_protocol' => null,
            'required' => false,
        ]);
    }

    public function getParent(): string
    {
        return UrlType::class;
    }

    public function getBlockPrefix(): string
    {
        return 'cb_link';
    }

    // Checked at save: a target gone later renders no link instead.
    private function validateReference(FormEvent $event): void
    {
        $value = $event->getForm()->getData();
        if (!LinkReference::isToken($value)) {
            return;
        }
        $reference = LinkReference::parse($value);
        $key = match (true) {
            $reference === null, $this->providers->get($reference->provider) === null => 'cb.link.invalid',
            $this->resolver->resolveOne($reference, $this->context()) === null => 'cb.link.not_found',
            default => null,
        };
        if ($key !== null) {
            $event->getForm()->addError(new FormError(
                $this->translator?->trans($key, [], 'content_blocks') ?? $key,
                $key,
            ));
        }
    }

    private function context(): LinkContext
    {
        return new LinkContext(
            RenderMode::PREVIEW,
            $this->requestStack?->getCurrentRequest()?->getLocale(),
        );
    }

    private function text(string|TranslatableInterface $label): string
    {
        if (\is_string($label)) {
            return $label;
        }

        return $this->translator !== null ? $label->trans($this->translator)
            : ($label instanceof \Stringable ? (string) $label : '');
    }
}
