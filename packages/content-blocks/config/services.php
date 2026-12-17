<?php

declare(strict_types=1);

use ContentBlocks\Asset\AssetResolverInterface;
use ContentBlocks\Asset\NullAssetResolver;
use ContentBlocks\BlockType\BlockTypeRegistry;
use ContentBlocks\Clipboard\BlockDataReplayer;
use ContentBlocks\Clipboard\BlockSnapshotSerializer;
use ContentBlocks\Clipboard\BlockSnapshotSerializerInterface;
use ContentBlocks\Clipboard\ClipboardPaster;
use ContentBlocks\Doctrine\ContentAreaTouchListener;
use ContentBlocks\History\ActionJournal;
use ContentBlocks\History\ActionLogStoreInterface;
use ContentBlocks\History\BuilderSession;
use ContentBlocks\History\DoctrineActionLogStore;
use ContentBlocks\History\SidebarOutcome;
use ContentBlocks\History\StateApplier;
use ContentBlocks\Palette\ColorPaletteRegistry;
use ContentBlocks\Palette\ConfigColorPaletteProvider;
use ContentBlocks\Preview\ContentAreaUrlResolverInterface;
use ContentBlocks\Preview\NullContentAreaUrlResolver;
use ContentBlocks\Publishing\ContentAreaPublisherInterface;
use ContentBlocks\Publishing\JournalPruningPublisher;
use ContentBlocks\Replace\ContentAreaProviderInterface;
use ContentBlocks\Replace\DefaultContentAreaProvider;
use ContentBlocks\Section\BuiltInSectionDecorator;
use ContentBlocks\Section\SectionCloner;
use ContentBlocks\Section\SectionClonerInterface;
use ContentBlocks\Section\SectionDecoratorCollection;
use ContentBlocks\Section\SectionSettingsDefaults;
use ContentBlocks\Section\SectionStyleRegistry;
use ContentBlocks\SectionTemplate\DenyAllSectionTemplateManager;
use ContentBlocks\SectionTemplate\SectionPosterBuilder;
use ContentBlocks\SectionTemplate\SectionTemplateInstantiator;
use ContentBlocks\SectionTemplate\SectionTemplateInstantiatorInterface;
use ContentBlocks\SectionTemplate\SectionTemplateManagerInterface;
use ContentBlocks\SectionTemplate\SectionTemplateSerializer;
use ContentBlocks\SectionTemplate\SectionTemplateSerializerInterface;
use ContentBlocks\Security\AccessCheckerInterface;
use ContentBlocks\Security\DenyAllAccessChecker;
use ContentBlocks\Transfer\ContentAreaExporter;
use ContentBlocks\Transfer\ContentAreaExporterInterface;
use ContentBlocks\Transfer\ContentAreaImporter;
use ContentBlocks\Transfer\ContentAreaImporterInterface;
use ContentBlocks\Versioning\ContentVersionUpgraderInterface;
use ContentBlocks\Versioning\DenyOnMismatchUpgrader;
use ContentBlocks\Versioning\EnvelopeUpgradeChain;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

use function Symfony\Component\DependencyInjection\Loader\Configurator\service;
use function Symfony\Component\DependencyInjection\Loader\Configurator\tagged_iterator;

return static function (ContainerConfigurator $container): void {
    // Shared by the decorator, the defaults provider and the form type, so
    // one override moves the pre-fill, the placeholder and the fallback.
    $container->parameters()
        // See docs/internals/versioning.md#the-content-version
        ->set('content_blocks.content_version', 1)
        ->set('content_blocks.css_layer', null)
        ->set('content_blocks.section.default_width_mode', 'full')
        ->set('content_blocks.section.default_max_width', 1320)
        ->set('content_blocks.section.gutter', null)
        // Written onto a section the builder creates. See SectionsController.
        ->set('content_blocks.section.initial_settings', [])
        // Resolved list; normally fed by `content_blocks.section.layouts`.
        ->set('content_blocks.section.layouts', ContentBlocks\Section\SectionLayoutRegistry::resolve([]))
        // Resolved map; normally fed by `content_blocks.picker`.
        ->set('content_blocks.picker.categories', ContentBlocks\BlockType\BlockCategoryRegistry::BUILT_IN)
        ->set('content_blocks.picker.blocks', [])
        // Whether each sidebar offers the free styling fields.
        ->set('content_blocks.styling.block', true)
        ->set('content_blocks.styling.section', true)
        // Slider options left out of the section and block sidebars.
        ->set('content_blocks.slider.hidden_options', [])
        // Read by ConfiguredBuilderStructureResolver.
        ->set('content_blocks.structure.sections', 'editable')
        ->set('content_blocks.structure.columns', true)
        // Read by ContentSchemaBuilder and the schema command / endpoint.
        // Read by AiFeatures; normally fed by `content_blocks.ai`. Off, as the
        // config's default: an action left out of this map would be on.
        ->set('content_blocks.ai.actions', array_fill_keys(ContentBlocks\Ai\AiAction::ALL, false))
        ->set('content_blocks.ai.tones', ContentBlocks\Ai\AiFeatures::DEFAULT_TONES)
        ->set('content_blocks.ai.max_sections', 8)
        ->set('content_blocks.schema.block_purposes', [])
        ->set('content_blocks.schema.examples', 3)
        // List of {label, color} entries; normally fed by the bundle's
        // semantic config (`content_blocks.palette`) via loadExtension().
        ->set('content_blocks.palette', [])
        // List of {name, label, css_class, settings} entries; normally fed
        // by the bundle's semantic config (`content_blocks.styles`).
        ->set('content_blocks.section_styles', []);

    // Upload endpoint limits; normally fed by the bundle's semantic config
    // (`content_blocks.upload.*`) via loadExtension().
    $container->parameters()
        ->set('content_blocks.upload.max_size', 10 * 1024 * 1024)
        ->set('content_blocks.upload.allowed_mime_types', [
            'image/jpeg',
            'image/png',
            'image/gif',
            'image/webp',
            'application/pdf',
        ])
        ->set('content_blocks.import.max_size', 50 * 1024 * 1024);

    $services = $container->services()
        ->defaults()
        ->autowire()
        ->autoconfigure()
        // Targeted: only a constructor literally declaring these names
        // picks them up.
        ->bind('int $defaultMaxWidth', '%content_blocks.section.default_max_width%')
        ->bind('string $defaultWidthMode', '%content_blocks.section.default_width_mode%')
        ->bind('$sectionGutter', '%content_blocks.section.gutter%')
        ->bind('array $initialSectionSettings', '%content_blocks.section.initial_settings%')
        // BlockComponent and SectionSidebarController.
        ->bind('bool $blockStyling', '%content_blocks.styling.block%')
        ->bind('bool $sectionStyling', '%content_blocks.styling.section%')
        ->bind('array $hiddenSliderOptions', '%content_blocks.slider.hidden_options%')
        ->bind('string $structureSections', '%content_blocks.structure.sections%')
        ->bind('bool $structureColumns', '%content_blocks.structure.columns%')
        ->bind('array $schemaBlockPurposes', '%content_blocks.schema.block_purposes%')
        ->bind('array $aiActions', '%content_blocks.ai.actions%')
        ->bind('array $aiTones', '%content_blocks.ai.tones%')
        ->bind('int $aiMaxSections', '%content_blocks.ai.max_sections%')
        ->bind('int $schemaExamples', '%content_blocks.schema.examples%')
        // ContentAreaTouchListener takes this one positionally.
        ->bind('int $contentVersion', '%content_blocks.content_version%')
        // Upload limits: consumed by UploadController.
        ->bind('int $uploadMaxSize', '%content_blocks.upload.max_size%')
        ->bind('array $uploadAllowedMimeTypes', '%content_blocks.upload.allowed_mime_types%')
        // Import file cap: consumed by ImportExportController.
        ->bind('int $importMaxSize', '%content_blocks.import.max_size%');

    $services->set(BlockTypeRegistry::class)
        ->public();
    $services->set(ContentBlocks\BlockType\BlockCategoryRegistry::class)
        ->args(['%content_blocks.picker.categories%', '%content_blocks.picker.blocks%']);

    // Deny all: the host must override this. See docs/guide/host-services.md
    $services->set(DenyAllAccessChecker::class);
    $services->alias(AccessCheckerInterface::class, DenyAllAccessChecker::class);

    // A login redirect answering a builder fetch becomes a readable 401.
    $services->set(ContentBlocks\Security\SessionExpiredResponseListener::class);
    // A preview is the draft: private, and framed by its own origin only.
    $services->set(ContentBlocks\Security\PreviewResponseListener::class);

    // Throws: the host must override this too.
    $services->set(NullContentAreaUrlResolver::class);
    $services->alias(ContentAreaUrlResolverInterface::class, NullContentAreaUrlResolver::class);

    // ---------- File storage / uploads ----------

    // Throws on upload. A host opts in through `upload.directory`, or by
    // aliasing the interface to its own storage.
    $services->set(ContentBlocks\Storage\NullFileStorage::class);
    $services->alias(ContentBlocks\Storage\FileStorageInterface::class, ContentBlocks\Storage\NullFileStorage::class);

    // Bridges export/import to FileStorageInterface, so with the null
    // storage behind it an export simply sees no assets.
    $services->set(NullAssetResolver::class);
    $services->set(ContentBlocks\Asset\FileStorageAssetResolver::class);
    $services->alias(AssetResolverInterface::class, ContentBlocks\Asset\FileStorageAssetResolver::class);

    // The single definition of "this references a stored file".
    // See docs/internals/assets.md#one-definition-of-a-reference
    $services->set(ContentBlocks\Asset\AssetReferenceCollector::class);

    // The package's own sources go through the same autoconfigured
    // interface a host uses — no privileged internal path.
    $services->set(ContentBlocks\Asset\ContentAreaAssetReferenceProvider::class);
    $services->set(ContentBlocks\Asset\SectionTemplateAssetReferenceProvider::class);

    // Sweep phase. Never runs on its own: the only caller is the console
    // command, and even that reports unless given --force.
    $services->set(ContentBlocks\Asset\AssetGarbageCollector::class)
        ->arg('$referenceProviders', tagged_iterator('content_blocks.asset_reference_provider'));

    $services->set(ContentBlocks\Command\CollectAssetsCommand::class);

    // Denied by default, and the route 404s until a host aliases it.
    // See docs/internals/assets.md#asset-routes-are-public-on-purpose
    $services->set(ContentBlocks\Asset\DenyAllAssetReportViewer::class);
    $services->alias(
        ContentBlocks\Asset\AssetReportViewerInterface::class,
        ContentBlocks\Asset\DenyAllAssetReportViewer::class,
    );

    // Passthrough by default — byte-for-byte the markup that predates it.
    // See docs/internals/assets.md#the-image-seam-ships-a-passthrough
    $services->set(ContentBlocks\Image\PassthroughImageUrlResolver::class);
    $services->alias(ContentBlocks\Image\ImageUrlResolverInterface::class, ContentBlocks\Image\PassthroughImageUrlResolver::class);

    $services->load('ContentBlocks\\Twig\\Component\\', '../src/Twig/Component/')
        ->tag('twig.component');

    $services->set(ContentBlocks\Twig\ContentBlocksExtension::class)
        ->tag('twig.extension');

    $services->set(ContentBlocks\Twig\ImageExtension::class)
        ->tag('twig.extension');

    $services->set(ContentBlocks\Twig\ResponsiveExtension::class)
        ->tag('twig.extension');

    $services->set(ContentBlocks\Twig\SliderExtension::class)
        ->args([service('translator')->nullOnInvalid()])
        ->tag('twig.extension');

    $services->set(ContentBlocks\Twig\LanguageExtension::class)
        ->tag('twig.extension');

    // Shared with the kit, so one key layers every public stylesheet.
    $services->set(ContentBlocks\PublicAsset\CssLayer::class)
        ->args(['%content_blocks.css_layer%'])
        ->public();
    $services->set(ContentBlocks\Twig\RoutingExtension::class)
        ->tag('twig.extension');

    $services->set(ContentBlocks\Section\SectionLayoutRegistry::class)
        ->args(['%content_blocks.section.layouts%']);
    $services->set(ContentBlocks\Twig\SectionLayoutExtension::class)
        ->tag('twig.extension');
    $services->set(ContentBlocks\Twig\ColorToneExtension::class)
        ->tag('twig.extension');

    // Without the render cache it does nothing; the cache gives it its pool.
    $services->set(ContentBlocks\Rendering\Cache\RenderCacheTags::class);
    $services->set(ContentBlocks\Twig\RenderCacheExtension::class)
        ->tag('twig.extension');

    // `assets.packages` needs framework.assets; without, paths stay as written.
    $services->set(ContentBlocks\Rendering\BlockAssetUrls::class)
        ->args([
            service('assets.packages')->nullOnInvalid(),
            service(ContentBlocks\Rendering\EntrypointResolverInterface::class)->nullOnInvalid(),
            service('router')->nullOnInvalid(),
            service(ContentBlocks\PublicAsset\CssLayer::class),
        ]);
    // The Encore adapter for block `entries`, only where the bundle is.
    // Another bundler: alias the interface to your own resolver.
    if (interface_exists(Symfony\WebpackEncoreBundle\Asset\EntrypointLookupCollectionInterface::class)) {
        $services->set(ContentBlocks\Rendering\EncoreEntrypointResolver::class)
            ->args([service('webpack_encore.entrypoint_lookup_collection')->nullOnInvalid()]);
        $services->alias(
            ContentBlocks\Rendering\EntrypointResolverInterface::class,
            ContentBlocks\Rendering\EncoreEntrypointResolver::class,
        );
    }
    $services->set(ContentBlocks\Rendering\BlockRenderer::class);
    // Rendering override seam: host decorates/replaces via the interface.
    $services->alias(ContentBlocks\Rendering\BlockRendererInterface::class, ContentBlocks\Rendering\BlockRenderer::class);
    $services->set(ContentBlocks\Rendering\AreaBlocks::class);
    $services->alias(ContentBlocks\Rendering\AreaBlocksInterface::class, ContentBlocks\Rendering\AreaBlocks::class);
    $services->set(ContentBlocks\Rendering\PreviewDependents::class);

    // The same tree as data. See docs/guide/headless.md
    $services->set(ContentBlocks\Headless\BlockJsonNormalizerCollection::class)
        ->args([tagged_iterator('content_blocks.block_json_normalizer')]);
    $services->set(ContentBlocks\Headless\ContentAreaNormalizer::class);
    $services->alias(ContentBlocks\Headless\ContentAreaNormalizerInterface::class, ContentBlocks\Headless\ContentAreaNormalizer::class);
    $services->set(ContentBlocks\Twig\HeadlessExtension::class)
        ->tag('twig.extension');

    // Each registered as its class and aliased to its interface, so a host
    // can decorate any of them without touching the package.
    $services->set(ContentBlocks\Publishing\ContentAreaPublisher::class);
    $services->alias(ContentAreaPublisherInterface::class, ContentBlocks\Publishing\ContentAreaPublisher::class);

    // ---------- Action history (Ctrl/Cmd-Z) ----------

    // See docs/internals/history.md
    $services->set(BuilderSession::class);
    $services->set(StateApplier::class);
    $services->set(DoctrineActionLogStore::class);
    $services->alias(ActionLogStoreInterface::class, DoctrineActionLogStore::class);
    $services->set(ActionJournal::class);
    $services->set(SidebarOutcome::class);
    $services->set(ContentBlocks\History\HistoryPreview::class);

    // Decorates the concrete publisher, so a host decoration of the interface
    // (what content-blocks-i18n does) still wraps this one.
    $services->set(JournalPruningPublisher::class)
        ->decorate(ContentBlocks\Publishing\ContentAreaPublisher::class);

    // Lowest priority = outermost: "before" precedes every other decorator,
    // "after" follows them, and a replaced publisher still dispatches.
    $services->set(ContentBlocks\Publishing\EventDispatchingPublisher::class)
        ->decorate(ContentAreaPublisherInterface::class, null, -1024)
        ->arg('$inner', service('.inner'));

    // Empty by default; cloning is unchanged without an observer. See
    // docs/internals/rendering.md#why-the-clone-notification-is-an-observer
    $services->set(ContentBlocks\Section\BlockCloneObserverCollection::class)
        ->args([tagged_iterator('content_blocks.block_clone_observer')])
        ->public();

    // Same seam, for what is stored beside a column (a translated tab title).
    $services->set(ContentBlocks\Section\ColumnCloneObserverCollection::class)
        ->args([tagged_iterator('content_blocks.column_clone_observer')])
        ->public();

    // And for what is stored beside a section (a translated tab title).
    $services->set(ContentBlocks\Section\SectionCloneObserverCollection::class)
        ->args([tagged_iterator('content_blocks.section_clone_observer')])
        ->public();

    $services->set(SectionCloner::class);
    $services->alias(SectionClonerInterface::class, SectionCloner::class);

    // Building content from code, and what the structural endpoints run.
    $services->set(ContentBlocks\Content\ContentManipulator::class);
    $services->alias(ContentBlocks\Content\ContentManipulatorInterface::class, ContentBlocks\Content\ContentManipulator::class);

    // Empty by default; an export carries the same payload it always did
    // until a bundle stores rows beside a block. See transfer.md.
    $services->set(ContentAreaExporter::class)
        ->arg('$extensions', tagged_iterator('content_blocks.transfer_extension'));
    $services->alias(ContentAreaExporterInterface::class, ContentAreaExporter::class);
    $services->set(ContentAreaImporter::class)
        ->arg('$extensions', tagged_iterator('content_blocks.transfer_extension'));
    $services->alias(ContentAreaImporterInterface::class, ContentAreaImporter::class);

    // Saving and inserting gate on the area; managing the library has none
    // to key off. See docs/internals/section-templates.md#managing-the-library
    $services->set(SectionTemplateSerializer::class);
    $services->alias(SectionTemplateSerializerInterface::class, SectionTemplateSerializer::class);
    $services->set(SectionTemplateInstantiator::class);
    $services->alias(SectionTemplateInstantiatorInterface::class, SectionTemplateInstantiator::class);
    $services->set(DenyAllSectionTemplateManager::class);
    $services->alias(SectionTemplateManagerInterface::class, DenyAllSectionTemplateManager::class);
    // Nothing to configure: a block type opts into a richer tile by
    // implementing BlockPreviewHintInterface.
    $services->set(SectionPosterBuilder::class);
    // Same seam, one level up: the tree's block rows read the same hint.
    $services->set(ContentBlocks\Builder\AreaTreeBuilder::class);
    // The content schema handed to a language model. The core contributors
    // run last, so a host's own can redraw a core field type.
    $services->set(ContentBlocks\Schema\PaletteColorFieldSchema::class)
        ->autoconfigure(false)
        ->tag('content_blocks.field_schema_contributor', ['priority' => -100]);
    $services->set(ContentBlocks\Schema\UploadFieldSchema::class)
        ->autoconfigure(false)
        ->tag('content_blocks.field_schema_contributor', ['priority' => -100]);
    $services->set(ContentBlocks\Schema\FormSchemaMapper::class)
        ->arg('$contributors', tagged_iterator('content_blocks.field_schema_contributor'));
    $services->set(ContentBlocks\Schema\SectionTemplateExamples::class);
    $services->set(ContentBlocks\Schema\ContentSchemaBuilder::class);
    $services->set(ContentBlocks\Command\SchemaCommand::class);

    // AI actions: inert until a host registers an AiProviderInterface.
    // See docs/guide/ai.md
    $services->set(ContentBlocks\Ai\AiFeatures::class)
        ->arg('$aiProviders', tagged_iterator('content_blocks.ai_provider'));
    $services->set(ContentBlocks\Ai\NullAiBriefProvider::class);
    $services->alias(ContentBlocks\Ai\AiBriefProviderInterface::class, ContentBlocks\Ai\NullAiBriefProvider::class);
    $services->set(ContentBlocks\Ai\GeneratedContentWriter::class);
    $services->set(ContentBlocks\Command\ApplyGeneratedCommand::class);

    // What editors may do to sections and columns; a host varies it by area.
    $services->set(ContentBlocks\Builder\ConfiguredBuilderStructureResolver::class);
    $services->alias(
        ContentBlocks\Builder\BuilderStructureResolverInterface::class,
        ContentBlocks\Builder\ConfiguredBuilderStructureResolver::class,
    );

    // Nothing here stores a clipboard: it lives in localStorage, which is
    // what makes the payload untrusted. See docs/internals/clipboard.md
    $services->set(BlockSnapshotSerializer::class);
    $services->alias(BlockSnapshotSerializerInterface::class, BlockSnapshotSerializer::class);
    $services->set(BlockDataReplayer::class);
    $services->set(ClipboardPaster::class);

    // The host's own schema generations, which the package cannot reason
    // about. See docs/internals/versioning.md#the-content-version
    $services->set(DenyOnMismatchUpgrader::class);
    $services->alias(ContentVersionUpgraderInterface::class, DenyOnMismatchUpgrader::class);

    // The package's own side of versioning. Ships empty, and must exist
    // before the first bump. See docs/internals/versioning.md
    $services->set(EnvelopeUpgradeChain::class)
        ->args([tagged_iterator('content_blocks.envelope_upgrader')]);

    // Usable out of the box; a host aliases its own for real labels.
    $services->set(DefaultContentAreaProvider::class);
    $services->alias(ContentAreaProviderInterface::class, DefaultContentAreaProvider::class);

    // Tagged rather than attributed, so the package needs no DoctrineBundle
    // dependency. See docs/internals/publishing.md
    $services->set(ContentAreaTouchListener::class)
        ->args(['%content_blocks.content_version%'])
        ->tag('doctrine.event_listener', ['event' => 'onFlush']);
    // One query for an area's tree, read before any full walk of it.
    $services->set(ContentBlocks\Doctrine\ContentAreaTreeLoader::class);

    // ---------- Section settings extension hooks ----------

    // Note: the section provider and decorator interfaces are auto-tagged in
    // the bundle's build(), so a host needs no explicit tag.

    $services->set(SectionStyleRegistry::class)
        ->args([tagged_iterator('content_blocks.section_style_provider')])
        ->public();

    $services->set(ContentBlocks\Section\TabStyleRegistry::class)
        ->args([tagged_iterator('content_blocks.tab_style_provider'), '%content_blocks.section.tab_styles%']);

    // Before any host provider, so a PHP provider re-using a name wins.
    $services->set(ContentBlocks\Section\ConfigSectionStyleProvider::class)
        ->args(['%content_blocks.section_styles%']);

    // ---------- Color palette ----------

    // A host adds more through ColorPaletteProviderInterface, autoconfigured.
    $services->set(ConfigColorPaletteProvider::class)
        ->args(['%content_blocks.palette%']);

    $services->set(ColorPaletteRegistry::class)
        ->args([tagged_iterator('content_blocks.color_palette_provider')])
        ->public();

    // ---------- UI icons (sidebar icon choices) ----------

    // Tagged by hand at the lowest priority: a host provider, autoconfigured
    // at 0, is read first and so redraws any core icon it names.
    $services->set(ContentBlocks\Icon\CoreUiIcons::class)
        ->autoconfigure(false)
        ->tag('content_blocks.ui_icon_provider', ['priority' => -1000]);

    $services->set(ContentBlocks\Icon\UiIconRegistry::class)
        ->args([tagged_iterator('content_blocks.ui_icon_provider')])
        ->public();

    $services->set(ContentBlocks\Twig\UiIconExtension::class)
        ->tag('twig.extension');

    // Built-in decorator runs first so host extensions can react to or
    // override its output via tag priority if needed.
    $services->set(BuiltInSectionDecorator::class);

    // Reads the `styling` sub-form from settings and emits CSS vars +
    // classes consumed by styling.css.
    $services->set(ContentBlocks\Section\StylingSectionDecorator::class);
    // After the two above, so a host's inline style wins.
    $services->set(ContentBlocks\Section\StylingDecoratorBridge::class)
        ->args([tagged_iterator('content_blocks.styling_decorator')]);
    // A column's own styling: not a pluggable chain, see rendering.md.
    $services->set(ContentBlocks\Section\StylingColumnDecorator::class);

    // Pre-populates the styling sub-form; `backgroundColor` is `''`. See
    // docs/internals/forms.md#the-transparent-background-default
    $services->set(ContentBlocks\Section\CoreStylingDefaults::class);

    // The root-level mirror of CoreStylingDefaults, so a centered section
    // with no explicit value still picks a cap.
    $services->set(ContentBlocks\Section\CoreSectionDefaults::class);

    $services->set(SectionDecoratorCollection::class)
        ->args([tagged_iterator('content_blocks.section_decorator')])
        ->public();

    $services->set(SectionSettingsDefaults::class)
        ->args([tagged_iterator('content_blocks.section_settings_defaults')])
        ->public();

    // ---------- Block decoration ----------

    // Auto-configured: any class implementing BlockDecoratorInterface
    // is tagged `content_blocks.block_decorator` (see ContentBlocksBundle).
    $services->set(ContentBlocks\Block\StylingBlockDecorator::class);
    $services->set(ContentBlocks\Block\VisibilityBlockDecorator::class);
    $services->set(ContentBlocks\Block\StylingDecoratorBridge::class)
        ->args([tagged_iterator('content_blocks.styling_decorator')]);

    $services->set(ContentBlocks\Block\BlockDecoratorCollection::class)
        ->args([tagged_iterator('content_blocks.block_decorator')])
        ->public();

    // The block-side mirror; `backgroundColor` is `''` here too. See
    // docs/internals/forms.md#the-transparent-background-default
    $services->set(ContentBlocks\Block\CoreBlockStylingDefaults::class);

    $services->set(ContentBlocks\Block\BlockDataDefaults::class)
        ->args([tagged_iterator('content_blocks.block_data_defaults')])
        ->public();

    // ---------- Block data resolution (render payload) ----------

    // Tagged by hand for its priority, hence autoconfigure(false):
    // autoconfiguration would tag it twice and it would run twice.
    $services->set(ContentBlocks\Rendering\CoreBlockDataResolver::class)
        ->autoconfigure(false)
        ->tag('content_blocks.block_data_resolver', ['priority' => 256]);

    // Last in the chain, after i18n: it resolves the locale's token.
    // See docs/internals/links.md#resolved-at-render
    $services->set(ContentBlocks\Link\LinkTokenResolver::class)
        ->autoconfigure(false)
        ->tag('content_blocks.block_data_resolver', [
            'priority' => ContentBlocks\Link\LinkTokenResolver::PRIORITY,
        ]);
    $services->set(ContentBlocks\Link\LinkResolver::class);
    // Autoconfigured: `extensions."content-blocks/links"` in an export.
    $services->set(ContentBlocks\Link\LinkTransferExtension::class);
    $services->set(ContentBlocks\Link\LinkProviderRegistry::class)
        ->args([tagged_iterator('content_blocks.link_provider')]);

    $services->set(ContentBlocks\Rendering\BlockDataResolverCollection::class)
        ->args([tagged_iterator('content_blocks.block_data_resolver')])
        ->public();

    // Empty by default: a column renders its own settings.
    $services->set(ContentBlocks\Rendering\ColumnSettingsResolverCollection::class)
        ->args([tagged_iterator('content_blocks.column_settings_resolver')])
        ->public();

    // Empty by default: a section renders its own settings.
    $services->set(ContentBlocks\Rendering\SectionSettingsResolverCollection::class)
        ->args([tagged_iterator('content_blocks.section_settings_resolver')])
        ->public();

    // Shared by both restore paths, so the union rule lives in one place.
    // See docs/internals/clipboard.md#which-keys-a-block-type-can-hold
    $services->set(ContentBlocks\Block\BlockDataKeys::class);

    // Minted on the draft-write path, so a reorder never shifts what
    // per-entry information points at. See docs/internals/clipboard.md
    $services->set(ContentBlocks\Block\CollectionItemIds::class);
    $services->set(ContentBlocks\Block\CollectionIdBackfiller::class);

    // One-off normalization of content stored before `_id` existed. The
    // #[AsCommand] attribute is picked up by console.command autoconfiguration.
    $services->set(ContentBlocks\Command\BackfillCollectionIdsCommand::class);

    // ---------- Builder topbar actions ----------

    // Merges provider contributions and a form's own `topbar_actions`.
    // See docs/internals/builder-extensions.md#ordering-and-collisions
    $services->set(ContentBlocks\Builder\BuilderActionCollection::class)
        ->args([tagged_iterator('content_blocks.builder_action_provider')])
        ->public();

    // Read by the shell template itself, so they appear wherever it renders.
    // See docs/internals/builder-extensions.md#two-halves-of-one-seam
    $services->set(ContentBlocks\Builder\BuilderShellFragmentCollection::class)
        ->args([tagged_iterator('content_blocks.builder_shell_extension')])
        ->public();

    $services->set(ContentBlocks\Twig\ShellFragmentsExtension::class)
        ->tag('twig.extension');

    $services->set(ContentBlocks\Twig\BuilderActionsExtension::class)
        ->tag('twig.extension');

    $services->set(ContentBlocks\Twig\HistoryStateExtension::class)
        ->tag('twig.extension');

    $services->set(ContentBlocks\Twig\BuilderStructureExtension::class)
        ->tag('twig.extension');

    $services->set(ContentBlocks\Twig\AiExtension::class)
        ->tag('twig.extension');

    // The area's draft, or one a bundle keeps beside it (a translation).
    $services->set(ContentBlocks\Publishing\UnpublishedChanges::class)
        ->args([tagged_iterator('content_blocks.unpublished_changes_provider')])
        ->public();
    // The locales a bundle holds a draft for, so Publish can choose them.
    $services->set(ContentBlocks\Publishing\LocaleDrafts::class)
        ->args([tagged_iterator('content_blocks.locale_drafts_provider')]);
    $services->set(ContentBlocks\Twig\UnpublishedChangesExtension::class)
        ->tag('twig.extension');

    // What templates and the clipboard carry beside a block. See
    // docs/internals/section-templates.md#rows-kept-beside-a-block
    $services->set(ContentBlocks\Snapshot\SnapshotExtensions::class)
        ->args([tagged_iterator('content_blocks.snapshot_extension')]);

    $services->set(ContentBlocks\Transfer\ImportSizeLimit::class);
    $services->set(ContentBlocks\Transfer\AssetPolicy::class);
    $services->set(ContentBlocks\Transfer\ImportStaging::class);
    $services->set(ContentBlocks\Transfer\ZipExportWriter::class);
    $services->set(ContentBlocks\Transfer\DefaultExportFilenameProvider::class);
    $services->alias(
        ContentBlocks\Transfer\ExportFilenameProviderInterface::class,
        ContentBlocks\Transfer\DefaultExportFilenameProvider::class,
    );

    // ---------- Content translation (convention only) ----------

    // Neither has a consumer here: the core ships the convention so it
    // freezes with 1.0. See docs/internals/forms.md
    $services->set(ContentBlocks\Form\Extension\TranslatableFieldTypeExtension::class)
        ->tag('form.type_extension');


    $services->set(ContentBlocks\Translation\TranslatableFields::class);
    $services->alias(
        ContentBlocks\Translation\TranslatableFieldsInterface::class,
        ContentBlocks\Translation\TranslatableFields::class,
    );

    // The attribute is a marker read by reflection, never instantiated,
    // hence the exclude. Its pairs come from BlockFormExtensionPass.
    $services->load('ContentBlocks\\Form\\', '../src/Form/')
        ->exclude('../src/Form/Extension/AsBlockFormExtension.php');

    // Not autoconfigured: Symfony 7.4's `routing.controllers` would mount
    // them a second time, unprefixed. @see docs/internals/bundle-boot.md
    $services->load('ContentBlocks\\Controller\\', '../src/Controller/')
        ->autoconfigure(false)
        ->tag('controller.service_arguments');
    $services->set(ContentBlocks\PublicAsset\AssetController::class)
        ->autoconfigure(false)
        ->tag('controller.service_arguments');
};
