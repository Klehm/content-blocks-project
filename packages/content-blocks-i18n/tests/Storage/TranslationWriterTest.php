<?php

declare(strict_types=1);

namespace ContentBlocks\I18n\Tests\Storage;

use ContentBlocks\I18n\Entity\BlockTranslation;
use ContentBlocks\I18n\Field\SourceDigest;
use ContentBlocks\I18n\Locale\TranslationLocales;
use ContentBlocks\I18n\Repository\BlockTranslationRepository;
use ContentBlocks\I18n\Storage\TranslationStore;
use ContentBlocks\I18n\Storage\TranslationWriter;
use ContentBlocks\I18n\Tests\Fixtures\CatalogFactory;
use ContentBlocks\I18n\Tests\Fixtures\Entities;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;

/**
 * The write gate. Everything reaching it is untrusted — a workbench payload or
 * a remote engine's output — so each refusal is pinned individually.
 */
final class TranslationWriterTest extends TestCase
{
    private TranslationStore $store;

    private function writer(): TranslationWriter
    {
        $repository = $this->createMock(BlockTranslationRepository::class);
        $repository->method('findOneFor')->willReturn(null);

        $this->store = new TranslationStore($repository, $this->createMock(EntityManagerInterface::class));

        return new TranslationWriter(
            $this->store,
            CatalogFactory::translatableFields(),
            new TranslationLocales('en', ['fr', 'de']),
            CatalogFactory::metadata(),
        );
    }

    // Carried, not measured: an outdated translation stays outdated.
    public function testARestoredTranslationKeepsTheDigestItWasCopiedWith(): void
    {
        $writer = $this->writer();
        $block = Entities::block(1, draft: $this->source());

        $result = $writer->restore($block, 'fr', [
            'heading' => 'Bienvenue',
            'body' => 'Livraison partout.',
            'align' => 'left',
            'items[aa11].label' => ['not' => 'text'],
        ], ['heading' => 'stale-digest']);

        $this->assertSame(['heading', 'body'], $result->written);
        $this->assertSame(['align' => 'not_translatable'], $result->rejected);
        $row = $this->store->find($block, 'fr');
        $this->assertSame('stale-digest', $row->getDraftDigests()['heading']);
        // None captured: read as current, as an import is.
        $this->assertSame('', $row->getDraftDigests()['body']);
    }

    public function testARestoredMediaValueIsCheckedLikeATypedOne(): void
    {
        $writer = $this->writer();
        $block = Entities::block(1, 'media_fixture', draft: ['src' => '/uploads/en.jpg']);

        $result = $writer->restore($block, 'fr', ['src' => 'javascript:alert(1)'], []);

        $this->assertSame(['src' => 'invalid_media'], $result->rejected);
    }

    public function testALocalizedImageOrVideoPathIsStored(): void
    {
        $writer = $this->writer();
        $block = Entities::block(1, 'media_fixture', draft: ['src' => '/uploads/en.jpg', 'video' => '/uploads/en.mp4']);

        $result = $writer->write($block, 'fr', [
            'src' => ' /uploads/fr.jpg ',
            'video' => 'https://cdn.example.com/fr.mp4',
        ]);

        $this->assertSame(['src', 'video'], $result->written);
        $this->assertSame(
            ['src' => '/uploads/fr.jpg', 'video' => 'https://cdn.example.com/fr.mp4'],
            $this->store->find($block, 'fr')->getDraftValues(),
        );
    }

    // Written raw to `src`: the form that guards block data never sees it.
    public function testAMediaValueWithAScriptSchemeIsRefused(): void
    {
        $writer = $this->writer();
        $block = Entities::block(1, 'media_fixture', draft: ['src' => '/uploads/en.jpg']);

        foreach (['javascript:alert(1)', "java\tscript:x", 'data:image/svg+xml,<svg/>', "/a\n.jpg"] as $value) {
            $result = $writer->write($block, 'fr', ['src' => $value]);

            $this->assertSame(['src' => 'invalid_media'], $result->rejected, $value);
        }
    }

    // `""` stores a blank text, but a blank picture means "use the source's".
    public function testABlankMediaValueClearsInsteadOfStoring(): void
    {
        $writer = $this->writer();
        $block = Entities::block(1, 'media_fixture', draft: ['src' => '/uploads/en.jpg']);
        $writer->write($block, 'fr', ['src' => '/uploads/fr.jpg']);

        $result = $writer->write($block, 'fr', ['src' => '  ']);

        $this->assertSame(['src'], $result->cleared);
        $this->assertSame([], $this->store->find($block, 'fr')->getDraftValues());
    }

    public function testALinkTakesAReferenceOrAUrlAndABlankIsTheSources(): void
    {
        $writer = $this->writer();
        $block = Entities::block(1, 'link_fixture', draft: ['url' => 'cb-link:page:4', 'text' => 'Read']);

        $result = $writer->write($block, 'de', ['url' => ' cb-link:page:9#team ']);
        $this->assertSame(['url'], $result->written);
        $this->assertSame('cb-link:page:9#team', $this->store->find($block, 'de')->getDraftValues()['url']);

        $writer->write($block, 'de', ['url' => 'https://example.de/']);
        $this->assertSame('https://example.de/', $this->store->find($block, 'de')->getDraftValues()['url']);

        $result = $writer->write($block, 'de', ['url' => '']);
        $this->assertSame(['url'], $result->cleared);
        $this->assertSame([], $this->store->find($block, 'de')->getDraftValues());
    }

    public function testAMalformedLinkReferenceIsRefused(): void
    {
        $writer = $this->writer();
        $block = Entities::block(1, 'link_fixture', draft: ['url' => 'cb-link:page:4']);

        foreach (['cb-link:', 'cb-link:Page!:4', 'cb-link:page:'] as $value) {
            $result = $writer->write($block, 'de', ['url' => $value]);
            $this->assertSame(['url' => 'invalid_link'], $result->rejected, $value);
        }
    }

    /** @return array<string, mixed> */
    private function source(): array
    {
        return [
            'heading' => 'Welcome',
            'body' => 'We ship worldwide.',
            'align' => 'center',
            'items' => [['_id' => 'aa11', 'label' => 'Fast delivery', 'url' => '/d', 'src' => '']],
        ];
    }

    public function testWritesATaggedFieldIntoTheDraftWithItsSourceDigest(): void
    {
        $writer = $this->writer();
        $block = Entities::block(1, draft: $this->source());

        $result = $writer->write($block, 'fr', ['heading' => 'Bienvenue']);

        $this->assertSame(['heading'], $result->written);

        $row = $this->store->find($block, 'fr');
        $this->assertInstanceOf(BlockTranslation::class, $row);
        $this->assertSame(['heading' => 'Bienvenue'], $row->getDraftValues());
        $this->assertSame(SourceDigest::of('Welcome'), $row->getDraftDigests()['heading']);
        // Draft only — Publish is what makes a translation public.
        $this->assertNull($row->getPublishedValues());
    }

    public function testRefusesAFieldTheBlockTypeDoesNotTagAsTranslatable(): void
    {
        // Tags are the allow-list, exactly as a block's form is the allow-list
        // for its own data. Refusing at write (rather than ignoring at render)
        // is what gets the mistake back to the caller.
        $result = $this->writer()->write(Entities::block(1, draft: $this->source()), 'fr', ['align' => 'centre']);

        $this->assertSame([], $result->written);
        $this->assertSame(['align' => 'not_translatable'], $result->rejected);
    }

    public function testRefusesAPathThatDoesNotExistInTheSource(): void
    {
        // A card the editor deleted in another tab, or a field the block type
        // dropped in a release.
        $result = $this->writer()->write(Entities::block(1, draft: $this->source()), 'fr', [
            'items[gone].label' => 'x',
        ]);

        $this->assertSame(['items[gone].label' => 'unknown_path'], $result->rejected);
    }

    public function testOneBadPathDoesNotCostTheRestOfTheBatch(): void
    {
        // The workbench autosaves several fields at once; losing nine good
        // writes to one stale reference would be the wrong trade.
        $result = $this->writer()->write(Entities::block(1, draft: $this->source()), 'fr', [
            'heading' => 'Bienvenue',
            'items[gone].label' => 'x',
            'body' => 'Nous livrons partout.',
        ]);

        $this->assertSame(['heading', 'body'], $result->written);
        $this->assertArrayHasKey('items[gone].label', $result->rejected);
    }

    public function testRefusesALocaleThatIsNotAConfiguredTarget(): void
    {
        $result = $this->writer()->write(Entities::block(1, draft: $this->source()), 'it', ['heading' => 'Benvenuto']);

        $this->assertSame(['heading' => 'unknown_locale'], $result->rejected);
    }

    public function testRefusesTheSourceLocaleAsATarget(): void
    {
        // The source *is* `Block.data`; a row for it would be a second,
        // silently diverging copy of the same text.
        $result = $this->writer()->write(Entities::block(1, draft: $this->source()), 'en', ['heading' => 'Hi']);

        $this->assertSame(['heading' => 'unknown_locale'], $result->rejected);
    }

    public function testNullClearsATranslationWhileEmptyStringStoresABlank(): void
    {
        // The distinction is load-bearing: a card with an optional subtitle in
        // English and none in German needs the blank, because clearing would
        // fall back and print the English subtitle on the German page.
        $writer = $this->writer();
        $block = Entities::block(1, draft: $this->source());

        $writer->write($block, 'fr', ['heading' => 'Bienvenue', 'body' => 'Texte']);
        $writer->write($block, 'fr', ['heading' => null, 'body' => '']);

        $row = $this->store->find($block, 'fr');
        $this->assertArrayNotHasKey('heading', $row->getDraftValues());
        $this->assertSame('', $row->getDraftValues()['body']);
    }

    public function testRefusesAValueOverTheLengthCap(): void
    {
        $block = Entities::block(1, draft: $this->source());
        $long = str_repeat('a', TranslationWriter::MAX_VALUE_LENGTH + 1);

        $result = $this->writer()->write($block, 'fr', ['heading' => $long]);

        $this->assertSame(['heading' => 'too_long'], $result->rejected);
    }

    public function testAWhollyRejectedBatchLeavesNoRowBehind(): void
    {
        $writer = $this->writer();
        $block = Entities::block(1, draft: $this->source());

        $writer->write($block, 'fr', ['align' => 'centre']);

        $this->assertNull($this->store->find($block, 'fr'));
    }

    public function testMarkUpToDateRefreshesTheDigestWithoutChangingTheValue(): void
    {
        $writer = $this->writer();
        $source = $this->source();
        $block = Entities::block(1, draft: $source);

        $writer->write($block, 'fr', ['heading' => 'Bienvenue']);

        // The English is rewritten; the French still says the right thing.
        $source['heading'] = 'Welcome!';
        $block->setDraftData($source);

        $result = $writer->markUpToDate($block, 'fr', ['heading']);
        $row = $this->store->find($block, 'fr');

        $this->assertSame(['heading'], $result->written);
        $this->assertSame('Bienvenue', $row->getDraftValues()['heading']);
        $this->assertSame(SourceDigest::of('Welcome!'), $row->getDraftDigests()['heading']);
    }

    public function testMarkUpToDateRefusesAFieldWithNoTranslation(): void
    {
        $writer = $this->writer();
        $block = Entities::block(1, draft: $this->source());

        $result = $writer->markUpToDate($block, 'fr', ['heading']);

        $this->assertSame(['heading' => 'no_translation'], $result->rejected);
    }

    public function testAPartialEditDoesNotUnpublishTheBlocksOtherFields(): void
    {
        // The first draft write copies the published payload forward; without
        // that, editing one field would silently drop every other translation
        // the block already had live.
        $repository = $this->createMock(BlockTranslationRepository::class);
        $block = Entities::block(1, draft: $this->source());

        $row = new BlockTranslation($block, 'fr');
        $row->setPublishedPayload(
            ['heading' => 'Bienvenue', 'body' => 'Texte'],
            ['heading' => SourceDigest::of('Welcome'), 'body' => SourceDigest::of('We ship worldwide.')],
        );

        $repository->method('findOneFor')->willReturn($row);
        $store = new TranslationStore($repository, $this->createMock(EntityManagerInterface::class));

        $writer = new TranslationWriter($store, CatalogFactory::translatableFields(), new TranslationLocales('en', ['fr']));
        $writer->write($block, 'fr', ['heading' => 'Bienvenue !']);

        $this->assertSame(
            ['heading' => 'Bienvenue !', 'body' => 'Texte'],
            $row->getDraftValues(),
        );
    }
}
