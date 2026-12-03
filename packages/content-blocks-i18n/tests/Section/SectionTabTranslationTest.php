<?php

declare(strict_types=1);

namespace ContentBlocks\I18n\Tests\Section;

use ContentBlocks\Asset\AssetReferenceCollector;
use ContentBlocks\Asset\AssetResolverInterface;
use ContentBlocks\Entity\Column;
use ContentBlocks\Entity\ContentArea;
use ContentBlocks\Entity\Section;
use ContentBlocks\I18n\Entity\SectionTranslation;
use ContentBlocks\I18n\Field\FieldStatus;
use ContentBlocks\I18n\Field\SourceDigest;
use ContentBlocks\I18n\Lifecycle\SectionTranslationCloneObserver;
use ContentBlocks\I18n\Lifecycle\TranslationDrafts;
use ContentBlocks\I18n\Lifecycle\TranslationPublisher;
use ContentBlocks\I18n\Locale\RenderLocaleResolverInterface;
use ContentBlocks\I18n\Locale\TranslationLocales;
use ContentBlocks\I18n\Machine\MachineTranslator;
use ContentBlocks\I18n\Machine\TranslationJob;
use ContentBlocks\I18n\Machine\TranslationOutcome;
use ContentBlocks\I18n\Machine\TranslationProviderInterface;
use ContentBlocks\I18n\Machine\TranslationProviderRegistry;
use ContentBlocks\I18n\Machine\TranslationRequest;
use ContentBlocks\I18n\Progress\BlockTranslationView;
use ContentBlocks\I18n\Progress\ColumnTranslationView;
use ContentBlocks\I18n\Progress\SectionTranslationView;
use ContentBlocks\I18n\Progress\TranslationInspector;
use ContentBlocks\I18n\Rendering\TranslationSectionSettingsResolver;
use ContentBlocks\I18n\Repository\BlockTranslationRepository;
use ContentBlocks\I18n\Repository\SectionTranslationRepository;
use ContentBlocks\I18n\Snapshot\TranslationSnapshotExtension;
use ContentBlocks\I18n\Storage\TranslationStore;
use ContentBlocks\I18n\Storage\TranslationWriter;
use ContentBlocks\I18n\Tests\Fixtures\CatalogFactory;
use ContentBlocks\I18n\Tests\Fixtures\Entities;
use ContentBlocks\I18n\Transfer\TranslationTransferExtension;
use ContentBlocks\Publishing\ContentAreaPublisherInterface;
use ContentBlocks\Publishing\PublishContext;
use ContentBlocks\Rendering\RenderContext;
use ContentBlocks\Section\SectionCloneObserverCollection;
use ContentBlocks\Section\SectionCloner;
use ContentBlocks\Transfer\AssetRewriter;
use ContentBlocks\Transfer\AssetTokenizer;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Translation\Translator;

/**
 * A section tab's title and subtitle, translated beside the section: every
 * place a column's tab title goes, these go too.
 */
final class SectionTabTranslationTest extends TestCase
{
    private const TAB = ['tab' => true, 'tabTitle' => 'Tarifs', 'tabSubtitle' => 'Par mois'];

    /** @var list<SectionTranslation> what the repository double holds */
    private array $rows = [];

    /** @var list<object> */
    private array $persisted = [];

    /** @var list<object> */
    private array $removed = [];

    // ---------- render ----------

    public function testThePublicPageReadsThePublishedTextsThePreviewTheDraft(): void
    {
        $section = $this->section(null, 100, 0, self::TAB);
        $row = new SectionTranslation($section, 'en');
        $row->setPublishedPayload(['tabTitle' => 'Pricing', 'tabSubtitle' => 'Monthly'], []);
        $row->setDraftValue('tabTitle', 'Prices', 'x');
        $this->rows = [$row];

        $resolver = $this->resolver('en');

        self::assertSame(
            ['tab' => true, 'tabTitle' => 'Pricing', 'tabSubtitle' => 'Monthly'],
            $resolver->resolve($section, RenderContext::forPublic(), self::TAB),
        );
        self::assertSame(
            ['tab' => true, 'tabTitle' => 'Prices', 'tabSubtitle' => 'Monthly'],
            $resolver->resolve($section, RenderContext::forPreview(), self::TAB),
        );
    }

    /** Title and subtitle fall back each on its own; blank is missing. */
    public function testEachTextFallsBackOnItsOwn(): void
    {
        $section = $this->section(null, 100, 0, self::TAB);
        $row = new SectionTranslation($section, 'en');
        $row->setPublishedPayload(['tabTitle' => 'Pricing', 'tabSubtitle' => '  '], []);
        $this->rows = [$row];

        self::assertSame(
            ['tab' => true, 'tabTitle' => 'Pricing', 'tabSubtitle' => 'Par mois'],
            $this->resolver('en')->resolve($section, RenderContext::forPublic(), self::TAB),
        );
    }

    public function testTheFallbackChainIsReadBeforeTheSource(): void
    {
        $section = $this->section(null, 100, 0, self::TAB);
        $row = new SectionTranslation($section, 'en');
        $row->setPublishedPayload(['tabTitle' => 'Pricing'], []);
        $this->rows = [$row];
        $locales = new TranslationLocales('fr', ['en', 'en_GB'], [], ['en_GB' => ['en']]);

        self::assertSame(
            'Pricing',
            $this->resolver('en_GB', $locales)->resolve($section, RenderContext::forPublic(), self::TAB)['tabTitle'],
        );
    }

    public function testANonTabNoLocaleOrNoSourceChangesNothing(): void
    {
        $section = $this->section(null, 100, 0, self::TAB);
        $row = new SectionTranslation($section, 'en');
        $row->setPublishedPayload(['tabTitle' => 'Pricing', 'tabSubtitle' => 'Monthly'], []);
        $this->rows = [$row];

        $plain = ['tab' => false, 'tabTitle' => 'Tarifs'];
        self::assertSame($plain, $this->resolver('en')->resolve($section, RenderContext::forPublic(), $plain));
        self::assertSame(self::TAB, $this->resolver(null)->resolve($section, RenderContext::forPublic(), self::TAB));
        // An untitled tab renders its number; a translation cannot name it.
        self::assertSame(['tab' => true], $this->resolver('en')->resolve($section, RenderContext::forPublic(), ['tab' => true]));
    }

    // ---------- write ----------

    public function testTheWriterAcceptsTheTabTextsOnlyAndStampsTheSource(): void
    {
        $section = $this->section(null, 100, 0, self::TAB);

        $result = $this->writer()->writeSection($section, 'en', [
            'tabTitle' => ' Pricing ',
            'tabSubtitle' => str_repeat('x', 200),
            'anchor' => 'x',
        ]);

        self::assertSame(['tabTitle', 'tabSubtitle'], $result->written);
        self::assertSame(['anchor' => 'not_translatable'], $result->rejected);
        $row = $this->persisted[0];
        self::assertInstanceOf(SectionTranslation::class, $row);
        self::assertSame('Pricing', $row->getDraftValues()['tabTitle']);
        self::assertSame(SectionTranslation::MAX_LENGTH, mb_strlen($row->getDraftValues()['tabSubtitle']));
        self::assertSame(SourceDigest::of('Tarifs'), $row->getDraftDigests()['tabTitle']);
    }

    public function testTheWriterRefusesAnUnknownLocaleATextWithNoSourceAndANonTab(): void
    {
        $titled = $this->section(null, 100, 0, ['tab' => true, 'tabTitle' => 'Tarifs']);

        self::assertSame(
            ['tabTitle' => 'unknown_locale'],
            $this->writer()->writeSection($titled, 'it', ['tabTitle' => 'x'])->rejected,
        );
        self::assertSame(
            ['tabSubtitle' => 'unknown_path'],
            $this->writer()->writeSection($titled, 'en', ['tabSubtitle' => 'x'])->rejected,
        );
        self::assertSame(
            ['tabTitle' => 'unknown_path'],
            $this->writer()->writeSection($this->section(null, 101, 1, ['tabTitle' => 'Tarifs']), 'en', ['tabTitle' => 'x'])->rejected,
        );
        self::assertSame([], $this->persisted);
    }

    public function testApprovingRestampsAnOutdatedText(): void
    {
        $section = $this->section(null, 100, 0, self::TAB);
        $row = new SectionTranslation($section, 'en');
        $row->setDraftPayload(['tabTitle' => 'Pricing'], ['tabTitle' => SourceDigest::of('Ancien')]);
        $this->rows = [$row];

        $result = $this->writer()->markSectionUpToDate($section, 'en', ['tabTitle', 'tabSubtitle']);

        self::assertSame(['tabTitle'], $result->written);
        self::assertSame(['tabSubtitle' => 'no_translation'], $result->rejected);
        self::assertSame(SourceDigest::of('Tarifs'), $row->getDraftDigests()['tabTitle']);
    }

    // ---------- inspect ----------

    /** A tab's texts come first, then its column titles, then its blocks. */
    public function testTheInspectorListsATabBeforeWhatItHolds(): void
    {
        $area = new ContentArea();
        Entities::id($area, 1);
        $tab = $this->section($area, 100, 0, self::TAB + ['display' => 'tabs']);
        $column = $this->column(10, $tab, 0, 'Détails');
        $column->addBlock(Entities::block(1, draft: ['heading' => 'Bonjour', 'body' => '', 'align' => 'a', 'items' => []]));
        $plain = $this->section($area, 200, 1, ['tabTitle' => 'Invisible']);
        $this->column(20, $plain, 0);

        $row = new SectionTranslation($tab, 'en');
        $row->setDraftPayload(
            ['tabTitle' => 'Pricing', 'tabSubtitle' => 'Monthly'],
            ['tabTitle' => SourceDigest::of('Tarifs'), 'tabSubtitle' => SourceDigest::of('Autre')],
        );
        $this->rows = [$row];

        $views = $this->inspector()->inspectArea($area, 'en');

        self::assertCount(3, $views);
        self::assertInstanceOf(SectionTranslationView::class, $views[0]);
        self::assertInstanceOf(ColumnTranslationView::class, $views[1]);
        self::assertInstanceOf(BlockTranslationView::class, $views[2]);
        self::assertSame('section-100', $views[0]->toArray()['key']);
        self::assertSame('section', $views[0]->toArray()['kind']);
        self::assertSame(1, $views[0]->sectionNumber);
        self::assertSame(
            [FieldStatus::TRANSLATED, FieldStatus::OUTDATED],
            array_map(static fn ($f) => $f->status, $views[0]->fields),
        );
        self::assertSame('cb_i18n.workbench.section_tab_title', $views[0]->fields[0]->label);
        self::assertNull($this->inspector()->inspectSection($plain, 'en'));
        self::assertSame(1, $this->inspector()->inspectSection($tab, 'en')?->sectionNumber);
    }

    public function testAMissingSubtitleIsNoWork(): void
    {
        $area = new ContentArea();
        Entities::id($area, 1);
        $tab = $this->section($area, 100, 0, ['tab' => true, 'tabTitle' => 'Tarifs', 'tabSubtitle' => ' ']);

        $view = $this->inspector()->inspectSection($tab, 'en');

        self::assertNotNull($view);
        self::assertSame(['tabTitle'], array_map(static fn ($f) => $f->path, $view->fields));
        self::assertSame(FieldStatus::MISSING, $view->fields[0]->status);
        self::assertSame(1, $this->inspector()->progressForArea($area, 'en')->missing);
    }

    // ---------- lifecycle ----------

    public function testPublishPromotesRowsDropsThoseOfDeletedSectionsAndKeepsOutOfScopeLocales(): void
    {
        $kept = $this->section(null, 100, 0, self::TAB);
        $gone = $this->section(null, 101, 1, self::TAB);
        $gone->setDeleted(true);
        $german = new SectionTranslation($kept, 'de');
        $german->setDraftPayload(['tabTitle' => 'Preise'], []);
        $this->rows = [$this->draftRow($kept, 'Pricing'), $this->draftRow($gone, 'Gone'), $german];

        $this->publisher()->publish(new ContentArea(), PublishContext::withLocales('en'));

        self::assertSame(['tabTitle' => 'Pricing'], $this->rows[0]->getPublishedValues());
        self::assertSame([$this->rows[1]], $this->removed);
        self::assertNull($german->getPublishedValues());
    }

    public function testDiscardRevertsPublishedSectionsAndDropsNewOnes(): void
    {
        $published = $this->section(null, 100, 0, self::TAB);
        $published->publish();
        $fresh = $this->section(null, 101, 1, self::TAB);
        $row = $this->draftRow($published, 'Pricing');
        $row->setPublishedPayload(['tabTitle' => 'Live'], []);
        $this->rows = [$row, $this->draftRow($fresh, 'New')];

        $this->publisher()->discardDraft(new ContentArea());

        self::assertFalse($row->hasUnpublishedChanges());
        self::assertSame(['tabTitle' => 'Live'], $row->getEffectiveValues());
        self::assertSame([$this->rows[1]], $this->removed);
    }

    public function testATabTextDraftLightsPublishForItsLocale(): void
    {
        $area = new ContentArea();
        Entities::id($area, 1);
        $section = $this->section($area, 100, 0, self::TAB);
        $this->rows = [$this->draftRow($section, 'Pricing')];

        $blocks = $this->createMock(BlockTranslationRepository::class);
        $blocks->method('findForArea')->willReturn([]);
        $drafts = new TranslationDrafts($blocks, null, $this->sectionRepository());

        self::assertSame(['en'], $drafts->pendingLocales($area));
        self::assertTrue($drafts->hasPending($area, 'en'));
    }

    public function testADuplicatedSectionCarriesItsTextsIntoTheCopysDraft(): void
    {
        $section = $this->section(null, 100, 0, self::TAB);
        $row = new SectionTranslation($section, 'en');
        $row->setPublishedPayload(['tabTitle' => 'Pricing'], ['tabTitle' => 'd']);
        $this->rows = [$row];

        $observer = new SectionTranslationCloneObserver($this->sectionRepository(), $this->em());
        $copy = (new SectionCloner(null, null, new SectionCloneObserverCollection([$observer])))
            ->cloneSection($section);

        $translation = $this->persisted[0];
        self::assertInstanceOf(SectionTranslation::class, $translation);
        self::assertSame($copy, $translation->getSection());
        self::assertSame(['tabTitle' => 'Pricing'], $translation->getDraftValues());
        self::assertSame(['tabTitle' => 'd'], $translation->getDraftDigests());
        self::assertNull($translation->getPublishedValues());
    }

    // ---------- snapshot ----------

    /** A template or the clipboard finds the section through its columns. */
    public function testASnapshotCarriesTheTextsThroughTheColumns(): void
    {
        $section = $this->section(null, 100, 0, self::TAB);
        $column = $this->column(10, $section, 0);
        $row = $this->draftRow($section, 'Pricing');
        $row->setDraftValue('tabSubtitle', 'Monthly', 'd2');
        $this->rows = [$row];

        $fragment = $this->snapshot()->capture([], ['c0' => $column]);

        self::assertSame(
            ['en' => ['values' => ['tabTitle' => 'Pricing', 'tabSubtitle' => 'Monthly'], 'digests' => ['tabTitle' => 'x', 'tabSubtitle' => 'd2']]],
            $fragment['section'],
        );

        $this->rows = [];
        $copy = $this->section(null, 0, 1, ['tab' => true, 'tabTitle' => 'Tarifs']);
        $landing = $this->column(0, $copy, 0);
        $fragment['section']['it'] = $fragment['section']['en'];

        $this->snapshot()->restore([], ['c0' => $landing], $fragment);

        // No subtitle in the copy: nothing to translate it from.
        self::assertCount(1, $this->persisted);
        self::assertSame($copy, $this->persisted[0]->getSection());
        self::assertSame(['tabTitle' => 'Pricing'], $this->persisted[0]->getDraftValues());
        self::assertSame(['tabTitle' => 'x'], $this->persisted[0]->getDraftDigests());
    }

    // ---------- transfer ----------

    public function testExportAndImportCarryTextsByPosition(): void
    {
        $area = new ContentArea();
        Entities::id($area, 1);
        $this->section($area, 100, 0, self::TAB);
        $second = $this->section($area, 101, 1, self::TAB);
        $this->rows = [$this->draftRow($second, 'Pricing')];

        $fragment = $this->transfer()->export($area, [], $this->tokenizer());

        self::assertSame(['s1' => ['en' => ['values' => ['tabTitle' => 'Pricing'], 'digests' => ['tabTitle' => 'x']]]], $fragment['sections']);

        // The importer places the n-th section at preview position n.
        $target = new ContentArea();
        $this->section($target, 0, 0, self::TAB);
        $landing = $this->section($target, 0, 1, self::TAB);
        $fragment['sections']['s1']['en']['values']['anchor'] = 'x';
        $fragment['sections']['s1']['it'] = ['values' => ['tabTitle' => 'Prezzi']];
        $fragment['sections']['s9'] = ['en' => ['values' => ['tabTitle' => 'Nowhere']]];

        $this->transfer()->import($target, [], $fragment, new AssetRewriter([]));

        self::assertCount(1, $this->persisted);
        self::assertSame($landing, $this->persisted[0]->getSection());
        self::assertSame(['tabTitle' => 'Pricing'], $this->persisted[0]->getDraftValues());
        self::assertSame(['tabTitle' => 'x'], $this->persisted[0]->getDraftDigests());
    }

    // ---------- machine translation ----------

    public function testTheMachineRunTranslatesTabTextsUnderTheirOwnRefs(): void
    {
        $area = new ContentArea();
        Entities::id($area, 1);
        $section = $this->section($area, 100, 0, self::TAB);
        $this->column(10, $section, 0);

        $provider = new class () implements TranslationProviderInterface {
            /** @var list<TranslationRequest> */
            public array $received = [];

            public function getName(): string
            {
                return 'recording';
            }

            public function getLabel(): string
            {
                return 'Recording';
            }

            public function supports(string $sourceLocale, string $targetLocale): bool
            {
                return true;
            }

            public function translate(array $requests, TranslationJob $job): array
            {
                $this->received = $requests;

                return array_map(
                    static fn (TranslationRequest $r) => TranslationOutcome::success($r->path, '[' . $job->targetLocale . '] ' . $r->text),
                    $requests,
                );
            }
        };
        $result = $this->machine($provider)->translateArea($area, 'en');

        $paths = ['section-100#tabTitle', 'section-100#tabSubtitle'];
        self::assertSame($paths, array_map(static fn ($r) => $r->path, $provider->received));
        self::assertNull($provider->received[0]->blockType);
        self::assertSame($paths, $result->translated);
        self::assertSame(
            ['tabTitle' => '[en] Tarifs', 'tabSubtitle' => '[en] Par mois'],
            $this->persisted[0]->getDraftValues(),
        );
    }

    // ---------- plumbing ----------

    /** @param array<string, mixed> $settings */
    private function section(?ContentArea $area, int $id, int $position, array $settings): Section
    {
        $section = new Section();
        if ($id !== 0) {
            Entities::id($section, $id);
        }
        $section->setPreviewPosition($position);
        $section->setDraftSettings($settings === [] ? null : $settings);
        $area?->addSection($section);

        return $section;
    }

    private function column(int $id, Section $section, int $position, ?string $label = null): Column
    {
        $column = new Column();
        if ($id !== 0) {
            Entities::id($column, $id);
        }
        $column->setPreviewPosition($position);
        if ($label !== null) {
            $column->setDraftSettings(['label' => $label]);
        }
        $section->addColumn($column);

        return $column;
    }

    private function draftRow(Section $section, string $title): SectionTranslation
    {
        $row = new SectionTranslation($section, 'en');
        $row->setDraftPayload(['tabTitle' => $title], ['tabTitle' => 'x']);

        return $row;
    }

    private function sectionRepository(): SectionTranslationRepository
    {
        $owned = fn (array $ids) => array_values(array_filter(
            $this->rows,
            static fn (SectionTranslation $r) => \in_array($r->getSection()?->getId(), $ids, true),
        ));

        $repository = $this->createMock(SectionTranslationRepository::class);
        $repository->method('findForArea')->willReturnCallback(
            fn (ContentArea $area, ?string $locale = null) => array_values(array_filter(
                $this->rows,
                static fn (SectionTranslation $r) => $locale === null || $r->getLocale() === $locale,
            )),
        );
        $repository->method('findForSectionIds')->willReturnCallback($owned);
        $repository->method('findOneFor')->willReturnCallback(
            fn (Section $section, string $locale) => array_values(array_filter(
                $this->rows,
                static fn (SectionTranslation $r) => $r->getSection() === $section && $r->getLocale() === $locale,
            ))[0] ?? null,
        );

        return $repository;
    }

    private function em(): EntityManagerInterface
    {
        $em = $this->createMock(EntityManagerInterface::class);
        $em->method('persist')->willReturnCallback(function (object $e): void {
            $this->persisted[] = $e;
        });
        $em->method('remove')->willReturnCallback(function (object $e): void {
            $this->removed[] = $e;
        });

        return $em;
    }

    private function blocks(): BlockTranslationRepository
    {
        $blocks = $this->createMock(BlockTranslationRepository::class);
        $blocks->method('findForArea')->willReturn([]);
        $blocks->method('findForBlockIds')->willReturn([]);

        return $blocks;
    }

    private function store(): TranslationStore
    {
        return new TranslationStore($this->blocks(), $this->em(), null, $this->sectionRepository());
    }

    private function resolver(?string $locale, ?TranslationLocales $locales = null): TranslationSectionSettingsResolver
    {
        return new TranslationSectionSettingsResolver($this->store(), new class ($locale) implements RenderLocaleResolverInterface {
            public function __construct(private readonly ?string $locale)
            {
            }

            public function resolve(RenderContext $context): ?string
            {
                return $this->locale;
            }
        }, $locales);
    }

    private function writer(?TranslationStore $store = null): TranslationWriter
    {
        return new TranslationWriter(
            $store ?? $this->store(),
            CatalogFactory::translatableFields(),
            new TranslationLocales('fr', ['en']),
        );
    }

    private function inspector(?TranslationStore $store = null): TranslationInspector
    {
        return new TranslationInspector(
            $store ?? $this->store(),
            CatalogFactory::create(),
            new TranslationLocales('fr', ['en']),
            CatalogFactory::registry(),
            new Translator('fr'),
        );
    }

    private function publisher(): TranslationPublisher
    {
        return new TranslationPublisher(
            $this->createMock(ContentAreaPublisherInterface::class),
            $this->blocks(),
            $this->store(),
            $this->em(),
            null,
            $this->sectionRepository(),
        );
    }

    private function snapshot(): TranslationSnapshotExtension
    {
        $store = $this->store();

        return new TranslationSnapshotExtension($this->blocks(), $store, $this->writer($store), null, $this->sectionRepository());
    }

    private function transfer(): TranslationTransferExtension
    {
        return new TranslationTransferExtension(
            $this->blocks(),
            $this->em(),
            null,
            new TranslationLocales('fr', ['en']),
            $this->sectionRepository(),
        );
    }

    private function machine(TranslationProviderInterface $provider): MachineTranslator
    {
        $store = $this->store();

        return new MachineTranslator(
            $this->inspector($store),
            $this->writer($store),
            new TranslationProviderRegistry([$provider], 'recording'),
            new TranslationLocales('fr', ['en']),
            new Translator('fr'),
        );
    }

    private function tokenizer(): AssetTokenizer
    {
        $resolver = $this->createMock(AssetResolverInterface::class);
        $resolver->method('isAssetPath')->willReturn(false);

        return new AssetTokenizer(new AssetReferenceCollector($resolver), $resolver);
    }
}
