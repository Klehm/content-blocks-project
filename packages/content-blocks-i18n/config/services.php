<?php

declare(strict_types=1);

use ContentBlocks\I18n\Asset\TranslationAssetReferenceProvider;
use ContentBlocks\I18n\Command\TranslateAreaCommand;
use ContentBlocks\I18n\Command\TranslationStatusCommand;
use ContentBlocks\I18n\Controller\AssetController;
use ContentBlocks\I18n\Controller\MachineTranslationController;
use ContentBlocks\I18n\Controller\WorkbenchController;
use ContentBlocks\I18n\Controller\WorkbenchPageController;
use ContentBlocks\I18n\Field\FieldMetadataReader;
use ContentBlocks\I18n\Field\TranslatableFieldCatalog;
use ContentBlocks\I18n\Lifecycle\TranslationCloneObserver;
use ContentBlocks\I18n\Lifecycle\TranslationPublisher;
use ContentBlocks\I18n\Locale\ConfiguredLocaleFallbacksProvider;
use ContentBlocks\I18n\Locale\ConfiguredTargetLocalesProvider;
use ContentBlocks\I18n\Locale\LocaleFallbacksProviderInterface;
use ContentBlocks\I18n\Locale\LocalizedPageUrlResolverInterface;
use ContentBlocks\I18n\Locale\NullLocalizedPageUrlResolver;
use ContentBlocks\I18n\Locale\RenderLocaleResolverInterface;
use ContentBlocks\I18n\Locale\RequestRenderLocaleResolver;
use ContentBlocks\I18n\Locale\TargetLocalesProviderInterface;
use ContentBlocks\I18n\Locale\TranslationLocales;
use ContentBlocks\I18n\Locale\TranslationLocalesFactory;
use ContentBlocks\I18n\Machine\MachineTranslator;
use ContentBlocks\I18n\Machine\NullTranslationProvider;
use ContentBlocks\I18n\Machine\TranslationProviderRegistry;
use ContentBlocks\I18n\Preview\PreviewLocaleListener;
use ContentBlocks\I18n\Progress\TranslationInspector;
use ContentBlocks\I18n\Rendering\PrefetchingBlockRenderer;
use ContentBlocks\I18n\Rendering\TranslationBlockDataResolver;
use ContentBlocks\I18n\Repository\BlockTranslationRepository;
use ContentBlocks\I18n\Storage\TranslationStore;
use ContentBlocks\I18n\Storage\TranslationWriter;
use ContentBlocks\I18n\Transfer\TranslationTransferExtension;
use ContentBlocks\I18n\Twig\I18nExtension;
use ContentBlocks\I18n\Workbench\PageBackUrlResolver;
use ContentBlocks\I18n\Workbench\WorkbenchBackUrlResolverInterface;
use ContentBlocks\Publishing\ContentAreaPublisherInterface;
use ContentBlocks\Rendering\BlockRendererInterface;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

use function Symfony\Component\DependencyInjection\Loader\Configurator\param;
use function Symfony\Component\DependencyInjection\Loader\Configurator\service;
use function Symfony\Component\DependencyInjection\Loader\Configurator\tagged_iterator;

return static function (ContainerConfigurator $container): void {
    // Configuring nothing leaves no target locales, so every seam is a
    // no-op and the rendered output is unchanged.
    $container->parameters()
        ->set('content_blocks_i18n.source_locale', 'en')
        ->set('content_blocks_i18n.locales', [])
        ->set('content_blocks_i18n.locale_labels', [])
        ->set('content_blocks_i18n.fallbacks', [])
        ->set('content_blocks_i18n.machine.default', null)
        ->set('content_blocks_i18n.workbench.public_links', true);

    $services = $container->services()
        ->defaults()
        ->autowire()
        ->autoconfigure();

    // ---------- Locales ----------

    $services->set(ConfiguredTargetLocalesProvider::class)
        ->args([param('content_blocks_i18n.locales')]);
    $services->alias(TargetLocalesProviderInterface::class, ConfiguredTargetLocalesProvider::class);

    $services->set(ConfiguredLocaleFallbacksProvider::class)
        ->args([param('content_blocks_i18n.fallbacks')]);
    $services->alias(LocaleFallbacksProviderInterface::class, ConfiguredLocaleFallbacksProvider::class);

    $services->set(TranslationLocales::class)
        ->factory([TranslationLocalesFactory::class, 'create'])
        ->args([
            param('content_blocks_i18n.source_locale'),
            service(TargetLocalesProviderInterface::class),
            param('content_blocks_i18n.locale_labels'),
            service(LocaleFallbacksProviderInterface::class),
        ])
        ->public();

    $services->set(RequestRenderLocaleResolver::class);
    $services->alias(RenderLocaleResolverInterface::class, RequestRenderLocaleResolver::class);

    // ---------- Storage ----------

    $services->set(BlockTranslationRepository::class)->tag('doctrine.repository_service');
    $services->set(ContentBlocks\I18n\Repository\ColumnTranslationRepository::class)->tag('doctrine.repository_service');
    $services->set(ContentBlocks\I18n\Repository\SectionTranslationRepository::class)->tag('doctrine.repository_service');
    $services->set(TranslationStore::class)->public();
    $services->set(TranslationWriter::class)->public();

    // ---------- Field catalog ----------

    $services->set(FieldMetadataReader::class);
    $services->set(TranslatableFieldCatalog::class)->public();
    $services->set(TranslationInspector::class)->public();

    // ---------- Render path ----------

    // Tagged by hand for its priority, hence autoconfigure(false): it would
    // otherwise tag twice and merge the locale payload twice.
    $services->set(TranslationBlockDataResolver::class)
        ->autoconfigure(false)
        ->autowire()
        ->tag('content_blocks.block_data_resolver', ['priority' => TranslationBlockDataResolver::PRIORITY]);

    // A tab title in the render locale; autoconfigured through its interface.
    $services->set(ContentBlocks\I18n\Rendering\TranslationColumnSettingsResolver::class);

    // A section tab's title and subtitle, and their copies: core seams of
    // this release, gated until the core floor moves past it.
    if (interface_exists(ContentBlocks\Rendering\SectionSettingsResolverInterface::class)) {
        $services->set(ContentBlocks\I18n\Rendering\TranslationSectionSettingsResolver::class);
        $services->set(ContentBlocks\I18n\Lifecycle\SectionTranslationCloneObserver::class);
    }

    // Warms the store with one query per area so the resolver above never
    // issues a query of its own. Purely an optimization — see the class.
    $services->set(PrefetchingBlockRenderer::class)
        ->decorate(BlockRendererInterface::class)
        ->args([service('.inner')]);
    // The same for the data render, a core 1.6 seam.
    if (interface_exists(ContentBlocks\Headless\ContentAreaNormalizerInterface::class)) {
        $services->set(ContentBlocks\I18n\Rendering\AreaTranslationPrefetch::class);
        $services->set(ContentBlocks\I18n\Rendering\PrefetchingContentAreaNormalizer::class)
            ->decorate(ContentBlocks\Headless\ContentAreaNormalizerInterface::class)
            ->args([service('.inner')]);
    }

    // ---------- Lifecycle ----------

    $services->set(TranslationPublisher::class)
        ->decorate(ContentAreaPublisherInterface::class)
        ->args([service('.inner')]);

    $services->set(TranslationCloneObserver::class);

    // Tells the builder a translation is waiting, and which locales.
    $services->set(ContentBlocks\I18n\Lifecycle\TranslationDrafts::class)->public();

    $services->set(ContentBlocks\I18n\Lifecycle\TranslationUnpublishedChanges::class);
    // Core 1.5 seam: the builder's Publish chooses its locales. Gated until
    // the core floor moves to ^1.5, the way 1.2's seams were.
    if (interface_exists(ContentBlocks\Publishing\LocaleDraftsProviderInterface::class)) {
        $services->set(ContentBlocks\I18n\Lifecycle\TranslationLocaleDrafts::class);
    }
    $services->set(ContentBlocks\I18n\Snapshot\TranslationSnapshotExtension::class);

    // The same duty for a payload that leaves the installation. See
    // docs/internals/i18n.md#translations-in-an-export
    $services->set(TranslationTransferExtension::class);

    // ---------- Machine translation ----------

    $services->set(NullTranslationProvider::class);

    $services->set(TranslationProviderRegistry::class)
        ->args([
            tagged_iterator('content_blocks_i18n.translation_provider'),
            param('content_blocks_i18n.machine.default'),
        ])
        ->public();

    $services->set(MachineTranslator::class)->public();

    // ---------- Preview ----------

    // Lets the workbench preview the host's own page in the target language
    // with no second URL resolver. See docs/internals/i18n.md#the-preview-pane
    $services->set(PreviewLocaleListener::class);

    // ---------- Workbench ----------

    // The back arrow; a host aliases the interface to point it at its admin.
    $services->set(PageBackUrlResolver::class);
    $services->alias(WorkbenchBackUrlResolverInterface::class, PageBackUrlResolver::class);

    // No URL for any language until the host aliases the interface.
    $services->set(NullLocalizedPageUrlResolver::class);
    $services->alias(LocalizedPageUrlResolverInterface::class, NullLocalizedPageUrlResolver::class);

    // Controllers are not autoconfigured, or `routing.controllers` mounts them
    // unprefixed. @see docs/internals/bundle-boot.md
    $services->set(WorkbenchPageController::class)
        ->autoconfigure(false)
        ->arg('$publicLinks', param('content_blocks_i18n.workbench.public_links'))
        ->tag('controller.service_arguments');
    // Core 1.6 seam, gated until the core floor moves to ^1.6.
    if (interface_exists(ContentBlocks\Storage\MediaLibraryInterface::class)) {
        $services->get(WorkbenchPageController::class)
            ->arg('$mediaLibrary', service(ContentBlocks\Storage\MediaLibraryInterface::class)->nullOnInvalid());
    }

    // Core 1.9 link references, gated until the core floor moves to ^1.9.
    if (class_exists(ContentBlocks\Link\LinkResolver::class)) {
        $services->set(ContentBlocks\I18n\Workbench\WorkbenchLinks::class)
            ->autoconfigure(false)
            ->args([
                service(ContentBlocks\Link\LinkResolver::class)->nullOnInvalid(),
                service(ContentBlocks\Link\LinkProviderRegistry::class)->nullOnInvalid(),
            ]);
        $services->get(WorkbenchPageController::class)
            ->arg('$links', service(ContentBlocks\I18n\Workbench\WorkbenchLinks::class));
    }

    // ---------- Assets ----------

    // Translated values reference files no block's data mentions. See
    // docs/internals/i18n.md#translated-values-hold-asset-references-too
    $services->set(TranslationAssetReferenceProvider::class);

    // ---------- Twig ----------

    $services->set(I18nExtension::class)->tag('twig.extension');

    // hreflang alternates for the host's public <head>.
    $services->set(ContentBlocks\I18n\Locale\AlternatePageLinks::class);
    $services->set(ContentBlocks\I18n\Twig\HreflangExtension::class)->tag('twig.extension');

    // ---------- HTTP + CLI ----------

    $services->set(WorkbenchController::class)->autoconfigure(false)
        ->tag('controller.service_arguments');
    $services->set(MachineTranslationController::class)->autoconfigure(false)
        ->tag('controller.service_arguments');
    $services->set(ContentBlocks\I18n\Controller\LocalePublishController::class)->autoconfigure(false)
        ->tag('controller.service_arguments');
    $services->set(AssetController::class)->autoconfigure(false)
        ->tag('controller.service_arguments');

    $services->set(TranslateAreaCommand::class);
    $services->set(TranslationStatusCommand::class);
};
