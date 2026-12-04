<?php

declare(strict_types=1);

namespace ContentBlocks\Tests\Transfer;

use ContentBlocks\Asset\AssetResolverInterface;
use ContentBlocks\Block\BlockDataKeys;
use ContentBlocks\BlockType\AbstractBlockType;
use ContentBlocks\BlockType\BlockTypeRegistry;
use ContentBlocks\Entity\ContentArea;
use ContentBlocks\Entity\Section;
use ContentBlocks\Form\Extension\BlockFormExtensionCollection;
use ContentBlocks\Form\Type\BlockFormType;
use ContentBlocks\Section\RestoredStructure;
use ContentBlocks\Transfer\ContentAreaExporter;
use ContentBlocks\Transfer\ContentAreaImporter;
use ContentBlocks\Transfer\ImportRefusedException;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\Forms;

final class ContentAreaImporterTest extends TestCase
{
    /** @var array<int, string> Binaries handed to store(), in call order. */
    private array $stored = [];

    private function makeResolver(): AssetResolverInterface
    {
        $this->stored = [];
        $resolver = $this->createMock(AssetResolverInterface::class);
        $resolver->method('store')->willReturnCallback(function (string $binary, string $extension): string {
            $this->stored[] = $binary;

            return sprintf('/uploads/imported-%d.%s', \count($this->stored), $extension);
        });

        return $resolver;
    }

    /**
     * Importer wired against a registry holding the `text` and `image`
     * fixtures the payloads below use. A type absent from the registry comes
     * back as a `missingBlockTypes` warning rather than aborting — pass
     * `withTypes: false` to exercise that.
     */
    private function importer(?AssetResolverInterface $resolver = null, bool $withTypes = true): ContentAreaImporter
    {
        $registry = new BlockTypeRegistry();
        if ($withTypes) {
            $registry->register(new FakeTextBlockType());
            $registry->register(new FakeImageBlockType());
        }

        $factory = Forms::createFormFactoryBuilder()
            ->addType(new BlockFormType(new BlockFormExtensionCollection()))
            ->getFormFactory();

        return new ContentAreaImporter(
            $resolver ?? $this->makeResolver(),
            $registry,
            new BlockDataKeys($registry, $factory),
        );
    }

    /** A real 1×1 PNG: the importer sniffs the bytes, not the claim. */
    private static function png(string $salt = ''): string
    {
        return base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==',
        ) . $salt;
    }

    private function makePayload(array $sections = [], array $assets = []): array
    {
        return [
            'format' => ContentAreaExporter::FORMAT,
            'contentArea' => ['sections' => $sections],
            'assets' => $assets,
        ];
    }

    /** Imported entries missing an id get one; those carried are kept. */
    public function testImportedCollectionEntriesGetTheirMissingIds(): void
    {
        $registry = \ContentBlocks\Tests\Block\CollectionIdBackfillerTest::registry();
        $factory = Forms::createFormFactoryBuilder()
            ->addType(new BlockFormType(new BlockFormExtensionCollection()))
            ->getFormFactory();
        $importer = new ContentAreaImporter(
            $this->makeResolver(),
            $registry,
            new BlockDataKeys($registry, $factory),
            collectionIds: \ContentBlocks\Tests\Block\CollectionIdBackfillerTest::backfillerFor($registry),
        );
        $target = new ContentArea();

        $importer->import($target, $this->makePayload([[
            'layout' => Section::LAYOUT_FULL,
            'columns' => [['preset' => 'col-12', 'blocks' => [['type' => 'grid', 'data' => [
                'rows' => [['_id' => 'r1', 'cells' => [['content' => 'A']]]],
            ]]]]],
        ]]));

        $rows = $target->getSections()[0]->getColumns()[0]->getBlocks()[0]->getDraftData()['rows'];
        $this->assertSame('r1', $rows[0]['_id']);
        $this->assertIsString($rows[0]['cells'][0]['_id'] ?? null);
    }

    public function testImportRejectsAnUnknownFormat(): void
    {
        $importer = $this->importer();

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Unsupported format');
        $importer->import(new ContentArea(), ['format' => 'something/v9']);
    }

    public function testImportRejectsAMissingSectionsKey(): void
    {
        $importer = $this->importer();

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('contentArea.sections');
        $importer->import(new ContentArea(), ['format' => ContentAreaExporter::FORMAT]);
    }

    public function testImportSoftDeletesExistingSectionsAndAddsDrafts(): void
    {
        $target = new ContentArea();
        $existing = new Section();
        $existing->setLayout(Section::LAYOUT_FULL);
        $target->addSection($existing);

        $payload = $this->makePayload([
            [
                'layout' => Section::LAYOUT_TWO_COLS,
                // `anchorId` stands for a host field: no filter drops it.
                'settings' => ['backgroundColor' => '#000', 'anchorId' => 'faq'],
                'columns' => [
                    ['preset' => 'col-6', 'blocks' => [['type' => 'text', 'data' => ['content' => 'imported']]]],
                    ['preset' => 'col-6', 'blocks' => []],
                ],
            ],
        ]);

        $result = $this->importer()->import($target, $payload);

        $this->assertSame(1, $result->sectionCount);
        $this->assertFalse($result->hasWarnings(), 'known types, known fields');
        $this->assertTrue($existing->isDeleted());

        $imported = $target->getSections()[1];
        $this->assertSame(Section::LAYOUT_TWO_COLS, $imported->getLayout());
        $this->assertSame(['backgroundColor' => '#000', 'anchorId' => 'faq'], $imported->getDraftSettings());
        $this->assertSame(0, $imported->getPreviewPosition());
        $this->assertCount(2, $imported->getColumns());

        $block = $imported->getColumns()[0]->getBlocks()[0];
        $this->assertSame('text', $block->getType());
        $this->assertSame(['content' => 'imported'], $block->getDraftData());
        // Never-published draft: publish commits it, discard drops it.
        $this->assertNull($block->getPublishedData());
    }

    public function testImportSanitizesColumnSettings(): void
    {
        $target = new ContentArea();
        $payload = $this->makePayload([
            ['layout' => Section::LAYOUT_FULL, 'columns' => [
                ['preset' => 'col-12', 'settings' => ['label' => 'Specs', 'script' => '<x>'], 'blocks' => []],
            ]],
        ]);

        $this->importer()->import($target, $payload);

        $column = $target->getSections()->first()->getColumns()->first();
        $this->assertSame(['label' => 'Specs'], $column->getDraftSettings());
    }

    // A layout or preset this install cannot render, or longer than the
    // column, would otherwise land verbatim.
    public function testImportKeepsOnlyALayoutAndPresetsThisInstallRenders(): void
    {
        $target = new ContentArea();
        $payload = $this->makePayload([
            ['layout' => str_repeat('x', 200), 'columns' => [
                ['preset' => 'col-6', 'blocks' => []],
                ['preset' => 'col-6" onclick="x', 'blocks' => []],
            ]],
            ['layout' => Section::LAYOUT_TWO_COLS, 'columns' => []],
        ]);

        $this->importer()->import($target, $payload);

        [$first, $second] = $target->getSections()->toArray();
        $this->assertSame(Section::LAYOUT_FULL, $first->getLayout());
        $this->assertSame(Section::LAYOUT_TWO_COLS, $second->getLayout());
        $this->assertSame(['col-6', 'col-12'], array_map(
            static fn ($c) => $c->getPreset(),
            $first->getColumns()->toArray(),
        ));
    }

    // Refused before any file is stored, so a refusal leaves nothing behind.
    public function testAnImportLargerThanAPageIsRefusedBeforeStoringFiles(): void
    {
        $section = ['layout' => Section::LAYOUT_FULL, 'columns' => [['preset' => 'col-12',
            'blocks' => array_fill(0, RestoredStructure::MAX_BLOCKS + 1, ['type' => 'text'])]]];

        try {
            $this->importer()->import(new ContentArea(), $this->makePayload(
                [$section],
                [str_repeat('a', 64) => ['data' => base64_encode(self::png()), 'extension' => 'png']],
            ));
            $this->fail('An oversized import must be refused.');
        } catch (ImportRefusedException) {
            $this->assertSame([], $this->stored);
        }
    }

    public function testABlockWithoutATypeIsNotImported(): void
    {
        $target = new ContentArea();
        $payload = $this->makePayload([
            ['layout' => Section::LAYOUT_FULL, 'columns' => [['preset' => 'col-12', 'blocks' => [
                ['data' => ['text' => 'orphan']],
                ['type' => ['text'], 'data' => []],
            ]]]],
        ]);

        $this->importer()->import($target, $payload);

        $this->assertCount(0, $target->getSections()->first()->getColumns()->first()->getBlocks());
    }

    public function testImportAssignsDensePreviewPositions(): void
    {
        $target = new ContentArea();
        $payload = $this->makePayload([
            ['layout' => Section::LAYOUT_FULL, 'columns' => []],
            ['layout' => Section::LAYOUT_FULL, 'columns' => []],
        ]);

        $this->importer()->import($target, $payload);

        $this->assertSame([0, 1], array_map(
            fn (Section $s) => $s->getPreviewPosition(),
            $target->getSections()->toArray(),
        ));
    }

    public function testAColumnsBackgroundImageIsMaterializedToo(): void
    {
        $binary = self::png('column');
        $hash = hash('sha256', $binary);
        $payload = $this->makePayload(
            [[
                'layout' => Section::LAYOUT_FULL,
                'columns' => [[
                    'preset' => 'col-12',
                    'settings' => ['styling' => ['backgroundImage' => 'asset://' . $hash, 'borderRadius' => ['desktop' => ['top' => 8]]]],
                    'blocks' => [],
                ]],
            ]],
            [$hash => ['mimeType' => 'image/png', 'extension' => 'png', 'data' => base64_encode($binary)]],
        );

        $target = new ContentArea();
        $this->importer()->import($target, $payload);

        $column = $target->getSections()[0]->getColumns()[0];
        $this->assertSame(
            ['styling' => ['backgroundImage' => '/uploads/imported-1.png', 'borderRadius' => ['desktop' => ['top' => 8]]]],
            $column->getDraftSettings(),
        );
    }

    public function testImportMaterializesAssetsAndRewritesTokens(): void
    {
        $binary = self::png('imported');
        $hash = hash('sha256', $binary);
        $payload = $this->makePayload(
            [[
                'layout' => Section::LAYOUT_FULL,
                'columns' => [[
                    'preset' => 'col-12',
                    'blocks' => [['type' => 'image', 'data' => ['src' => 'asset://' . $hash]]],
                ]],
            ]],
            [$hash => ['mimeType' => 'image/png', 'extension' => 'png', 'data' => base64_encode($binary)]],
        );

        $target = new ContentArea();
        $this->importer()->import($target, $payload);

        $this->assertSame([$binary], $this->stored);
        $block = $target->getSections()[0]->getColumns()[0]->getBlocks()[0];
        $this->assertSame('/uploads/imported-1.png', $block->getDraftData()['src']);
    }

    /**
     * The other half of the rich-text fix: the exporter now emits tokens
     * *inside* markup, so the importer has to substitute them in place instead
     * of only recognizing a token that is the whole value.
     */
    public function testImportRewritesAssetTokensEmbeddedInMarkup(): void
    {
        $binary = self::png('inline');
        $hash = hash('sha256', $binary);
        $payload = $this->makePayload(
            [[
                'layout' => Section::LAYOUT_FULL,
                'columns' => [[
                    'preset' => 'col-12',
                    'blocks' => [[
                        'type' => 'text',
                        'data' => ['content' => '<p>Hi</p><img src="asset://' . $hash . '" alt="Hero">'],
                    ]],
                ]],
            ]],
            [$hash => ['mimeType' => 'image/png', 'extension' => 'png', 'data' => base64_encode($binary)]],
        );

        $target = new ContentArea();
        $this->importer()->import($target, $payload);

        $block = $target->getSections()[0]->getColumns()[0]->getBlocks()[0];
        $this->assertSame(
            '<p>Hi</p><img src="/uploads/imported-1.png" alt="Hero">',
            $block->getDraftData()['content'],
        );
    }

    public function testImportLeavesAnUnknownEmbeddedTokenInPlace(): void
    {
        $payload = $this->makePayload([[
            'layout' => Section::LAYOUT_FULL,
            'columns' => [[
                'preset' => 'col-12',
                'blocks' => [['type' => 'text', 'data' => ['content' => '<img src="asset://deadbeef">']]],
            ]],
        ]]);

        $target = new ContentArea();
        $this->importer()->import($target, $payload);

        $block = $target->getSections()[0]->getColumns()[0]->getBlocks()[0];
        $this->assertSame('<img src="asset://deadbeef">', $block->getDraftData()['content']);
    }

    public function testImportLeavesUnknownAssetTokensInPlace(): void
    {
        $payload = $this->makePayload([[
            'layout' => Section::LAYOUT_FULL,
            'columns' => [[
                'preset' => 'col-12',
                'blocks' => [['type' => 'image', 'data' => ['src' => 'asset://deadbeef']]],
            ]],
        ]]);

        $target = new ContentArea();
        $this->importer()->import($target, $payload);

        $block = $target->getSections()[0]->getColumns()[0]->getBlocks()[0];
        // Unknown hash: surfaced as-is instead of silently dropped.
        $this->assertSame('asset://deadbeef', $block->getDraftData()['src']);
    }

    public function testImportRejectsMalformedAssetEntries(): void
    {
        $payload = $this->makePayload([], ['somehash' => ['data' => 42]]);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Malformed asset entry');
        $this->importer()->import(new ContentArea(), $payload);
    }

    public function testTheStoredExtensionComesFromTheBytesNotTheClaim(): void
    {
        $binary = self::png();
        $hash = hash('sha256', $binary);
        $payload = $this->makePayload([], [
            $hash => ['mimeType' => 'image/png', 'extension' => 'php', 'data' => base64_encode($binary)],
        ]);
        $extensions = [];
        $resolver = $this->createMock(AssetResolverInterface::class);
        $resolver->method('store')->willReturnCallback(
            function (string $binary, string $extension) use (&$extensions): string {
                $extensions[] = $extension;

                return '/uploads/x.' . $extension;
            },
        );

        $this->importer($resolver)->import(new ContentArea(), $payload);

        $this->assertSame(['png'], $extensions);
    }

    public function testAScriptDressedAsAnImageIsRefusedAndNothingIsStored(): void
    {
        $png = self::png();
        $payload = $this->makePayload([], [
            hash('sha256', $png) => ['mimeType' => 'image/png', 'extension' => 'png', 'data' => base64_encode($png)],
            'evil' => [
                'mimeType' => 'image/png',
                'extension' => 'php',
                'data' => base64_encode('<?php system($_GET["c"]);'),
            ],
        ]);

        try {
            $this->importer()->import(new ContentArea(), $payload);
            $this->fail('A PHP file must not be imported.');
        } catch (\InvalidArgumentException $e) {
            $this->assertStringContainsString('is not allowed', $e->getMessage());
        }
        $this->assertSame([], $this->stored, 'checked before anything is stored');
    }

    public function testAnAssetLargerThanTheUploadLimitIsRefused(): void
    {
        $binary = self::png(str_repeat('x', 2048));
        $registry = new BlockTypeRegistry();
        $importer = new ContentAreaImporter(
            $this->makeResolver(),
            $registry,
            new BlockDataKeys($registry, Forms::createFormFactoryBuilder()
                ->addType(new BlockFormType(new BlockFormExtensionCollection()))
                ->getFormFactory()),
            policy: new \ContentBlocks\Transfer\AssetPolicy(1024),
        );

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('too large');
        $importer->import(new ContentArea(), $this->makePayload([], [
            'big' => ['mimeType' => 'image/png', 'extension' => 'png', 'data' => base64_encode($binary)],
        ]));
    }

    /** @param array<string, string> $files path => bytes this site holds */
    private function siteHolding(array $files): AssetResolverInterface
    {
        $resolver = $this->createMock(AssetResolverInterface::class);
        $resolver->method('isAssetPath')->willReturnCallback(
            static fn (string $v): bool => str_starts_with($v, '/uploads/'),
        );
        $resolver->method('read')->willReturnCallback(
            static fn (string $p): ?string => $files[$p] ?? null,
        );
        $resolver->expects($this->never())->method('store');

        return $resolver;
    }

    /** @return array<string, mixed> one image block per listed file */
    private function manifest(array $assets): array
    {
        $blocks = array_map(
            static fn (string $hash): array => ['type' => 'image', 'data' => ['src' => 'asset://' . $hash]],
            array_keys($assets),
        );

        return $this->makePayload(
            [['layout' => Section::LAYOUT_FULL, 'columns' => [['preset' => 'col-12', 'blocks' => $blocks]]]],
            $assets,
        );
    }

    /** @return list<string> */
    private static function sources(ContentArea $target): array
    {
        return array_map(
            static fn ($block): string => $block->getDraftData()['src'],
            $target->getSections()[0]->getColumns()[0]->getBlocks()->toArray(),
        );
    }

    public function testFilesTheServerStagedResolveTheirTokens(): void
    {
        $hash = hash('sha256', 'staged');
        $target = new ContentArea();

        $result = $this->importer($this->siteHolding([]))->import(
            $target,
            $this->manifest([$hash => ['extension' => 'png', 'size' => 6, 'path' => '/uploads/far.png']]),
            [$hash => '/uploads/content-blocks/blocks/staged.png'],
        );

        $this->assertSame(['/uploads/content-blocks/blocks/staged.png'], self::sources($target));
        $this->assertSame([], $result->missingAssets);
    }

    public function testASourcePathHoldingTheSameBytesHereIsReused(): void
    {
        $hash = hash('sha256', 'same-site');
        $target = new ContentArea();

        $result = $this->importer($this->siteHolding(['/uploads/here.png' => 'same-site']))->import(
            $target,
            $this->manifest([$hash => ['extension' => 'png', 'size' => 9, 'path' => '/uploads/here.png']]),
        );

        $this->assertSame(['/uploads/here.png'], self::sources($target));
        $this->assertSame([], $result->missingAssets);
    }

    public function testAFileNotFoundHereFallsBackToItsPathAndIsReported(): void
    {
        $gone = hash('sha256', 'gone');
        $other = hash('sha256', 'other bytes');
        $target = new ContentArea();

        $result = $this->importer($this->siteHolding(['/uploads/b.png' => 'not the same']))->import(
            $target,
            $this->manifest([
                $gone => ['extension' => 'png', 'size' => 4, 'path' => '/uploads/a.png'],
                $other => ['extension' => 'png', 'size' => 11, 'path' => '/uploads/b.png'],
            ]),
        );

        $this->assertSame(['/uploads/a.png', '/uploads/b.png'], self::sources($target));
        $this->assertSame(['/uploads/a.png', '/uploads/b.png'], $result->missingAssets);
    }

    public function testImportRejectsInvalidBase64AssetData(): void
    {
        $payload = $this->makePayload([], ['somehash' => ['extension' => 'png', 'data' => '%%%not-base64%%%']]);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid base64');
        $this->importer()->import(new ContentArea(), $payload);
    }

    public function testBlocksWhoseTypeIsUnknownHereAreSkipped(): void
    {
        // A payload from another installation naturally references blocks this
        // app doesn't have. Importing them would leave inert placeholders the
        // editor can neither see nor edit, so they are left out and reported —
        // the JSON file remains the archive.
        $target = new ContentArea();
        $payload = $this->makePayload([[
            'layout' => Section::LAYOUT_FULL,
            'columns' => [['preset' => 'col-12', 'blocks' => [
                ['type' => 'text', 'data' => ['content' => 'first']],
                ['type' => 'countdown', 'data' => ['ends' => 'soon']],
                ['type' => 'countdown', 'data' => ['ends' => 'later']],
                ['type' => 'text', 'data' => ['content' => 'second']],
            ]]],
        ]]);

        $result = $this->importer()->import($target, $payload);

        $this->assertSame(1, $result->sectionCount, 'the section still came in');
        $this->assertSame(2, $result->skippedBlockCount);
        $this->assertSame(['countdown'], $result->skippedBlockTypes, 'types listed once, not per block');
        $this->assertTrue($result->hasWarnings());

        // The usable blocks came in, densely positioned.
        $blocks = array_values($target->getSections()[0]->getColumns()[0]->getBlocks()->toArray());
        $this->assertCount(2, $blocks);
        $this->assertSame(['first', 'second'], array_map(fn ($b) => $b->getDraftData()['content'], $blocks));
        $this->assertSame([0, 1], array_map(fn ($b) => $b->getPreviewPosition(), $blocks));
    }

    public function testUnknownDataKeysWarnWithoutDroppingThem(): void
    {
        $target = new ContentArea();
        $payload = $this->makePayload([[
            'layout' => Section::LAYOUT_FULL,
            'columns' => [['preset' => 'col-12', 'blocks' => [
                ['type' => 'text', 'data' => ['content' => 'ok', 'legacy' => 'v', 'styling' => ['gap' => 1]]],
            ]]],
        ]]);

        $result = $this->importer()->import($target, $payload);

        // `styling` is a real form field, `legacy` is nobody's.
        $this->assertSame(
            [['blockType' => 'text', 'unknownKeys' => ['legacy']]],
            $result->unknownFields,
        );
        $this->assertSame(0, $result->skippedBlockCount, 'an unknown key never costs the block');

        $data = $target->getSections()[0]->getColumns()[0]->getBlocks()[0]->getDraftData();
        $this->assertSame('v', $data['legacy'], 'never dropped');
    }

    public function testASkippedBlockReportsNoFieldWarnings(): void
    {
        // It never got built, so reporting its keys would bury the one warning
        // that matters — that the block did not come in at all.
        $target = new ContentArea();
        $payload = $this->makePayload([[
            'layout' => Section::LAYOUT_FULL,
            'columns' => [['preset' => 'col-12', 'blocks' => [
                ['type' => 'text', 'data' => ['content' => 'x', 'whatever' => 1]],
            ]]],
        ]]);

        $result = $this->importer(withTypes: false)->import($target, $payload);

        $this->assertSame(['text'], $result->skippedBlockTypes);
        $this->assertSame([], $result->unknownFields);
        $this->assertCount(0, $target->getSections()[0]->getColumns()[0]->getBlocks());
    }

    public function testTheIncomingContentVersionIsIgnored(): void
    {
        // A version number means something only inside the app that issued it:
        // "12" there and "12" here have no relation. The target gets stamped
        // with the LOCAL version by ContentAreaTouchListener on flush, so the
        // importer must not carry the foreign one over.
        $target = new ContentArea();
        $target->setContentVersion(4);

        $payload = $this->makePayload([['layout' => Section::LAYOUT_FULL, 'columns' => []]]);
        $payload['contentVersion'] = 99;

        $this->importer()->import($target, $payload);

        $this->assertSame(4, $target->getContentVersion(), 'untouched by the payload');
    }

    public function testExportImportRoundTripPreservesTheTree(): void
    {
        // Build a source area, export it, import into a fresh target, and
        // compare a second export of the target: byte-identical content.
        $source = new ContentArea();
        $section = new Section();
        $section->setLayout(Section::LAYOUT_TWO_COLS);
        $section->setDraftSettings(['gap' => '2rem']);
        $section->setPreviewPosition(0);
        $source->addSection($section);
        foreach (['col-6', 'col-6'] as $i => $preset) {
            $column = new \ContentBlocks\Entity\Column();
            $column->setPreset($preset);
            $column->setPreviewPosition($i);
            $section->addColumn($column);
        }
        // Column settings travel too, and only where they are set.
        $section->getColumns()[0]->setDraftSettings(['label' => 'Overview']);
        $block = new \ContentBlocks\Entity\Block();
        $block->setType('text');
        $block->setDraftData(['content' => 'round-trip']);
        $block->setPreviewPosition(0);
        $section->getColumns()[0]->addBlock($block);

        $neverAsset = $this->createMock(AssetResolverInterface::class);
        $neverAsset->method('isAssetPath')->willReturn(false);

        $exporter = new ContentAreaExporter($neverAsset);
        $exported = $exporter->export($source);

        $target = new ContentArea();
        $this->importer($neverAsset)->import($target, $exported);
        $reExported = $exporter->export($target);

        $this->assertSame($exported['contentArea'], $reExported['contentArea']);
        $this->assertSame(['label' => 'Overview'], $exported['contentArea']['sections'][0]['columns'][0]['settings']);
        $this->assertArrayNotHasKey('settings', $exported['contentArea']['sections'][0]['columns'][1]);
    }
}

/**
 * The registry keys by the *static* getType(), so each fixture type needs its
 * own class rather than a constructor-parameterized factory.
 */
final class FakeTextBlockType extends AbstractBlockType
{
    public function getType(): string
    {
        return 'text';
    }

    public function getLabel(): string
    {
        return 'Text';
    }

    public function buildForm(FormBuilderInterface $builder, array $data): void
    {
    }

    public function getDefaultData(): array
    {
        return ['content' => ''];
    }
}

final class FakeImageBlockType extends AbstractBlockType
{
    public function getType(): string
    {
        return 'image';
    }

    public function getLabel(): string
    {
        return 'Image';
    }

    public function buildForm(FormBuilderInterface $builder, array $data): void
    {
    }

    public function getDefaultData(): array
    {
        return ['src' => ''];
    }
}
