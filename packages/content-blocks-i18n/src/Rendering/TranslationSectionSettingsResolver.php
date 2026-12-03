<?php

declare(strict_types=1);

namespace ContentBlocks\I18n\Rendering;

use ContentBlocks\Entity\Section;
use ContentBlocks\I18n\Entity\SectionTranslation;
use ContentBlocks\I18n\Locale\RenderLocaleResolverInterface;
use ContentBlocks\I18n\Locale\TranslationLocales;
use ContentBlocks\I18n\Storage\TranslationStore;
use ContentBlocks\Rendering\RenderContext;
use ContentBlocks\Rendering\RenderMode;
use ContentBlocks\Rendering\SectionSettingsResolverInterface;

/**
 * A section's tab title and subtitle in the render locale, each falling back
 * on its own, a blank one like a missing one.
 *
 * @see docs/internals/i18n.md#section-tabs-are-translated-beside-the-section
 */
final class TranslationSectionSettingsResolver implements SectionSettingsResolverInterface
{
    public function __construct(
        private readonly TranslationStore $store,
        private readonly RenderLocaleResolverInterface $localeResolver,
        private readonly ?TranslationLocales $locales = null,
    ) {
    }

    public function resolve(Section $section, RenderContext $context, array $settings): array
    {
        // Only a tab shows these texts; anything else costs no lookup.
        if (($settings['tab'] ?? false) !== true) {
            return $settings;
        }

        $locale = $this->localeResolver->resolve($context);
        if ($locale === null) {
            return $settings;
        }

        $candidates = [$locale, ...$this->locales?->getFallbacks($locale) ?? []];
        foreach (SectionTranslation::PATHS as $path) {
            $source = $settings[$path] ?? null;
            // Nothing to translate from: the text only renders where it is set.
            if (!\is_string($source) || trim($source) === '') {
                continue;
            }

            foreach ($candidates as $candidate) {
                $payload = $this->store->sectionPayloadFor($section, $candidate, $context->mode ?? RenderMode::PUBLIC);
                $text = $payload['values'][$path] ?? null;

                if (\is_string($text) && trim($text) !== '') {
                    $settings[$path] = $text;

                    break;
                }
            }
        }

        return $settings;
    }
}
