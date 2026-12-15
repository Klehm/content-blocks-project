<?php

declare(strict_types=1);

namespace ContentBlocks\Tests\Rendering;

use ContentBlocks\BlockType\AbstractBlockType;
use ContentBlocks\BlockType\BlockCategoryRegistry;
use ContentBlocks\BlockType\BlockTypeRegistry;
use ContentBlocks\BlockType\UncachedBlockInterface;
use ContentBlocks\Builder\BuilderStructure;
use ContentBlocks\Entity\Block;
use ContentBlocks\Entity\Column;
use ContentBlocks\Entity\ContentArea;
use ContentBlocks\Entity\Section;
use ContentBlocks\Rendering\BlockDataResolverCollection;
use ContentBlocks\Rendering\BlockDataResolverInterface;
use ContentBlocks\Rendering\BlockRenderer;
use ContentBlocks\Rendering\Cache\CachingBlockRenderer;
use ContentBlocks\Rendering\Cache\RenderCacheKeyPartInterface;
use ContentBlocks\Rendering\Cache\RenderCacheTags;
use ContentBlocks\Rendering\CoreBlockDataResolver;
use ContentBlocks\Rendering\RenderContext;
use ContentBlocks\Rendering\RenderMode;
use ContentBlocks\Section\SectionLayoutRegistry;
use ContentBlocks\Security\AccessCheckerInterface;
use ContentBlocks\Security\AllowAllAccessChecker;
use ContentBlocks\Security\DenyAllAccessChecker;
use ContentBlocks\Tests\Fixtures\FixedBuilderStructureResolver;
use ContentBlocks\Twig\SectionLayoutExtension;
use PHPUnit\Framework\TestCase;
use Symfony\Bridge\Twig\Extension\RoutingExtension;
use Symfony\Bridge\Twig\Extension\TranslationExtension;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Routing\RequestContext;
use Symfony\Contracts\Translation\TranslatorInterface;
use Symfony\Contracts\Translation\TranslatorTrait;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;

final class BlockRendererTest extends TestCase
{
    /**
     * Public mode shows the last published state: published blocks, at their
     * published `position` (not previewPosition).
     *
     * A soft-deleted block is still one of them. `deleted` is a draft flag —
     * an intent to remove at the next Publish — so honouring it here would
     * mean an editor pressing Delete edits the live site, which is precisely
     * what {@see PublishedRenderImmutabilityTest} exists to forbid.
     */
    public function testPublicModeShowsPublishedStateAndOrdersByPosition(): void
    {
        $area = $this->makeArea();

        $section = $this->makeSection($area, layout: Section::LAYOUT_FULL, position: 0, previewPosition: 0);
        $column = $this->makeColumn($section, position: 0, previewPosition: 0);

        // Three blocks: one published, one published then soft-deleted, one
        // never published.
        $published = $this->makeBlock($column, type: 'text', publishedData: ['title' => 'Visible'], position: 0, previewPosition: 0);
        $deleted = $this->makeBlock($column, type: 'text', publishedData: ['title' => 'Doomed'], position: 1, previewPosition: 1);
        $deleted->setDeleted(true);
        $neverPublished = $this->makeBlock($column, type: 'text', publishedData: null, draftData: ['title' => 'Pending'], position: 2, previewPosition: 2);

        $renderer = $this->makeRenderer(mode: RenderMode::PUBLIC);
        $html = $renderer->render($area, new RenderContext(RenderMode::PUBLIC));

        $this->assertStringContainsString('Visible', $html);
        $this->assertStringContainsString('Doomed', $html);
        $this->assertStringNotContainsString('Pending', $html);
        // …and without the draft marker: nothing on a public page is "pending".
        $this->assertStringNotContainsString('data-cb-deleted', $html);

        // No preview markers / overlay script in public mode.
        $this->assertStringNotContainsString('data-cb-block-id', $html);
        $this->assertStringNotContainsString('preview-overlay', $html);
    }

    /**
     * A section (and its columns) added in the builder is not on the public
     * page until Publish stamps it — otherwise adding one would drop an empty
     * section onto the live site, at position 0, ahead of everything.
     */
    public function testPublicModeSkipsSectionsAndColumnsThatWereNeverPublished(): void
    {
        $area = $this->makeArea();

        $live = $this->makeSection($area, layout: Section::LAYOUT_FULL, position: 0, previewPosition: 0);
        $liveColumn = $this->makeColumn($live, position: 0, previewPosition: 0);
        $this->makeBlock($liveColumn, type: 'text', publishedData: ['title' => 'Live'], position: 0, previewPosition: 0);

        $fresh = $this->makeSection($area, layout: Section::LAYOUT_TWO_COLS, position: 0, previewPosition: 1, published: false);
        $freshColumn = $this->makeColumn($fresh, position: 0, previewPosition: 0, published: false);
        $this->makeBlock($freshColumn, type: 'text', publishedData: null, draftData: ['title' => 'Draft'], position: 0, previewPosition: 0);

        $html = $this->makeRenderer(mode: RenderMode::PUBLIC)->render($area, new RenderContext(RenderMode::PUBLIC));

        $this->assertStringContainsString('Live', $html);
        $this->assertStringNotContainsString('Draft', $html);
        $this->assertSame(1, substr_count($html, '<section'), 'the unpublished section has no wrapper on the public page either');
    }

    /**
     * A published block dragged into another column keeps its published home
     * on the public page — the drag writes the column FK, which is the draft
     * location, and `publishedColumnId` is the note it leaves behind.
     */
    public function testPublicModeKeepsADraggedBlockInThePublishedColumn(): void
    {
        $area = $this->makeArea();

        $section = $this->makeSection($area, layout: Section::LAYOUT_TWO_COLS, position: 0, previewPosition: 0);
        $left = $this->makeColumn($section, position: 0, previewPosition: 0, id: 201);
        $right = $this->makeColumn($section, position: 1, previewPosition: 1, id: 202);

        $this->makeBlock($left, type: 'text', publishedData: ['title' => 'Stay'], position: 0, previewPosition: 0);
        $dragged = $this->makeBlock($left, type: 'text', publishedData: ['title' => 'Dragged'], position: 1, previewPosition: 1);
        $dragged->moveTo($right);

        $html = $this->makeRenderer(mode: RenderMode::PUBLIC)->render($area, new RenderContext(RenderMode::PUBLIC));

        $columns = explode('<div class="cb-col', $html);
        $this->assertStringContainsString('Dragged', $columns[1], 'still in the left column publicly');
        $this->assertStringNotContainsString('Dragged', $columns[2]);

        // …while the builder shows it where the editor dropped it.
        $preview = $this->makeRenderer(mode: RenderMode::PREVIEW)->render($area, new RenderContext(RenderMode::PREVIEW));
        $previewColumns = explode('<div class="cb-col', $preview);
        $this->assertStringNotContainsString('Dragged', $previewColumns[1]);
        $this->assertStringContainsString('Dragged', $previewColumns[2]);
    }

    /**
     * Preview mode keeps every entity (deleted ones get a marker), uses
     * draftData when present, orders by previewPosition.
     */
    public function testPreviewModeIncludesEverythingWithMarkers(): void
    {
        $area = $this->makeArea();

        $section = $this->makeSection($area, layout: Section::LAYOUT_FULL, position: 0, previewPosition: 0);
        $column = $this->makeColumn($section, position: 0, previewPosition: 0);

        // Block with both published and draft: draft wins in preview.
        $edited = $this->makeBlock($column, type: 'text', publishedData: ['title' => 'Old'], draftData: ['title' => 'New'], position: 0, previewPosition: 0);
        // Soft-deleted: still rendered, with marker.
        $deleted = $this->makeBlock($column, type: 'text', publishedData: ['title' => 'Goodbye'], position: 1, previewPosition: 1);
        $deleted->setDeleted(true);

        $renderer = $this->makeRenderer(mode: RenderMode::PREVIEW);
        $html = $renderer->render($area, new RenderContext(RenderMode::PREVIEW));

        $this->assertStringContainsString('New', $html);
        $this->assertStringNotContainsString('Old', $html);
        $this->assertStringContainsString('Goodbye', $html);
        $this->assertStringContainsString('data-cb-deleted="1"', $html);
        $this->assertStringContainsString('data-cb-block-id', $html);
        $this->assertStringContainsString('data-cb-section-id', $html);
        $this->assertStringContainsString('data-cb-column-id', $html);
        $this->assertStringContainsString('content_blocks_asset_preview_overlay', $html);
    }

    /**
     * `?cb_chrome=0` — draft content, none of the builder's editing furniture.
     *
     * The distinction this pins is between the two things preview mode used to
     * mean at once: *which data* is rendered (draft) and *what is rendered
     * around it* (toolbars, tray, handles). A reader of a draft — a reviewer,
     * an approver, the translation workbench's preview pane — wants the first
     * without the second, and hiding the chrome in CSS afterwards does not
     * count: the overlay script would still load, bind and post messages.
     */
    public function testPreviewWithoutChromeRendersDraftContentAsAReaderWillSeeIt(): void
    {
        $area = $this->makeArea();

        $section = $this->makeSection($area, layout: Section::LAYOUT_FULL, position: 0, previewPosition: 0);
        $column = $this->makeColumn($section, position: 0, previewPosition: 0);

        $edited = $this->makeBlock($column, type: 'text', publishedData: ['title' => 'Old'], draftData: ['title' => 'New'], position: 0, previewPosition: 0);
        $deleted = $this->makeBlock($column, type: 'text', publishedData: ['title' => 'Goodbye'], position: 1, previewPosition: 1);
        $deleted->setDeleted(true);

        $renderer = $this->makeRenderer(mode: RenderMode::PREVIEW, query: ['cb_chrome' => '0']);
        $html = $renderer->render($area, new RenderContext(RenderMode::PREVIEW));

        // Draft data, exactly as in a normal preview.
        $this->assertStringContainsString('New', $html);
        $this->assertStringNotContainsString('Old', $html);

        // None of the editing furniture, at the source rather than hidden.
        $this->assertStringNotContainsString('content_blocks_asset_preview_overlay', $html);
        $this->assertStringNotContainsString('content_blocks_asset_builder', $html);
        $this->assertStringNotContainsString('cb-add-section-tray', $html);
        $this->assertStringNotContainsString('cb-section-handle', $html);
        $this->assertStringNotContainsString('cb-add-block-inline', $html);

        // Pending deletions are left out: with no chrome to strike them
        // through, showing them would read as live content.
        $this->assertStringNotContainsString('Goodbye', $html);

        // Ids stay: they are what lets a caller scroll to a block and swap one
        // in place — the whole reason this is an iframe and not a screenshot.
        $this->assertStringContainsString('data-cb-block-id', $html);
    }

    /**
     * The chrome is opt-out, so every preview URL that predates it is
     * unchanged.
     */
    public function testPreviewKeepsItsChromeUnlessAskedOtherwise(): void
    {
        $area = $this->makeArea();
        $section = $this->makeSection($area, layout: Section::LAYOUT_FULL, position: 0, previewPosition: 0);
        $column = $this->makeColumn($section, position: 0, previewPosition: 0);
        $this->makeBlock($column, type: 'text', publishedData: null, draftData: ['title' => 'New'], position: 0, previewPosition: 0);

        foreach ([[], ['cb_chrome' => '1'], ['cb_chrome' => 'yes']] as $query) {
            $html = $this->makeRenderer(mode: RenderMode::PREVIEW, query: $query)
                ->render($area, new RenderContext(RenderMode::PREVIEW));

            $this->assertStringContainsString('content_blocks_asset_preview_overlay', $html, json_encode($query));
            $this->assertStringContainsString('cb-add-section-tray', $html, json_encode($query));
        }
    }

    // Blocks only: no handle, no frame, one "Add a block" for an empty area.
    public function testHiddenSectionsShowNeitherHandleNorSectionTray(): void
    {
        $area = $this->makeArea();
        $section = $this->makeSection($area, layout: Section::LAYOUT_FULL, position: 0, previewPosition: 0);
        $column = $this->makeColumn($section, position: 0, previewPosition: 0);
        $this->makeBlock($column, type: 'text', publishedData: null, draftData: ['title' => 'New'], position: 0, previewPosition: 0);
        $hidden = new BuilderStructure(BuilderStructure::SECTIONS_HIDDEN);
        $renderer = $this->makeRenderer(mode: RenderMode::PREVIEW, structure: $hidden);

        $html = $renderer->render($area, new RenderContext(RenderMode::PREVIEW));

        $this->assertStringContainsString('data-cb-sections="hidden"', $html);
        $this->assertStringNotContainsString('cb-section-handle', $html);
        $this->assertStringNotContainsString('data-cb-add-section', $html);
        $this->assertStringNotContainsString('data-cb-add-block-area', $html, 'not empty: the column has its own');
        $this->assertStringContainsString('cb-add-block-inline', $html);
        $this->assertStringContainsString('id="cb-overlay-structure">{"sections":"hidden","columns":false}', $html);
        $this->assertStringNotContainsString('cb-section-handle', $renderer->renderSection($section));
    }

    public function testAnEmptyBlocksOnlyAreaOffersToAddABlock(): void
    {
        $html = $this->makeRenderer(mode: RenderMode::PREVIEW, structure: new BuilderStructure(BuilderStructure::SECTIONS_HIDDEN))
            ->render($this->makeArea(), new RenderContext(RenderMode::PREVIEW));

        $this->assertStringContainsString('data-cb-add-block-area', $html);
        $this->assertStringNotContainsString('data-cb-add-section', $html);
    }

    // Fixed sections stay selectable, but nothing adds one.
    public function testFixedSectionsKeepTheirHandleButLoseTheTray(): void
    {
        $area = $this->makeArea();
        $this->makeSection($area, layout: Section::LAYOUT_FULL, position: 0, previewPosition: 0);

        $html = $this->makeRenderer(mode: RenderMode::PREVIEW, structure: new BuilderStructure(BuilderStructure::SECTIONS_FIXED))
            ->render($area, new RenderContext(RenderMode::PREVIEW));

        $this->assertStringContainsString('cb-section-handle', $html);
        $this->assertStringNotContainsString('cb-add-section-tray', $html);
        $this->assertStringNotContainsString('data-cb-insert-template', $html);
    }

    /** A public page never had chrome, and asking for it cannot conjure any. */
    public function testChromeIsNeverAddedToAPublicRender(): void
    {
        $area = $this->makeArea();
        $section = $this->makeSection($area, layout: Section::LAYOUT_FULL, position: 0, previewPosition: 0);
        $column = $this->makeColumn($section, position: 0, previewPosition: 0);
        $this->makeBlock($column, type: 'text', publishedData: ['title' => 'Visible'], position: 0, previewPosition: 0);

        $html = $this->makeRenderer(mode: RenderMode::PUBLIC, query: ['cb_chrome' => '1'])
            ->render($area, new RenderContext(RenderMode::PUBLIC));

        $this->assertStringContainsString('Visible', $html);
        $this->assertStringNotContainsString('content_blocks_asset_preview_overlay', $html);
        $this->assertStringNotContainsString('cb-add-section-tray', $html);
    }

    /**
     * In preview, sort is by previewPosition — verify order swap when
     * preview/published positions differ.
     */
    public function testPreviewSortsByPreviewPosition(): void
    {
        $area = $this->makeArea();
        $section = $this->makeSection($area, layout: Section::LAYOUT_FULL, position: 0, previewPosition: 0);
        $column = $this->makeColumn($section, position: 0, previewPosition: 0);

        $a = $this->makeBlock($column, type: 'text', publishedData: ['title' => 'A'], position: 0, previewPosition: 1);
        $b = $this->makeBlock($column, type: 'text', publishedData: ['title' => 'B'], position: 1, previewPosition: 0);

        $renderer = $this->makeRenderer(mode: RenderMode::PREVIEW);
        $html = $renderer->render($area, new RenderContext(RenderMode::PREVIEW));

        $this->assertLessThan(strpos($html, 'A'), strpos($html, 'B'), 'B should appear before A in preview (previewPosition 0 vs 1)');

        $publicHtml = $renderer->render($area, new RenderContext(RenderMode::PUBLIC));
        $this->assertLessThan(strpos($publicHtml, 'B'), strpos($publicHtml, 'A'), 'A should appear before B in public (position 0 vs 1)');
    }

    /**
     * Deletion cascades visually: a block in a deleted section is rendered
     * with the deleted marker even if its own `deleted` flag is false.
     */
    public function testDeletedFlagCascadesFromSection(): void
    {
        $area = $this->makeArea();

        $section = $this->makeSection($area, layout: Section::LAYOUT_FULL, position: 0, previewPosition: 0);
        $section->setDeleted(true);
        $column = $this->makeColumn($section, position: 0, previewPosition: 0);
        $block = $this->makeBlock($column, type: 'text', publishedData: ['title' => 'Survives'], position: 0, previewPosition: 0);
        // Note: block itself is NOT deleted.

        $renderer = $this->makeRenderer(mode: RenderMode::PREVIEW);
        $html = $renderer->render($area, new RenderContext(RenderMode::PREVIEW));

        // Three deleted markers: section, column (cascaded), block (cascaded).
        $this->assertSame(3, substr_count($html, 'data-cb-deleted="1"'));
    }

    /**
     * A deleted section is still in the preview DOM, hidden. It must not keep
     * the area out of its empty state, or the overlay and a reload disagree.
     */
    public function testAreaWithOnlyDeletedSectionsRendersTheEmptyState(): void
    {
        $area = $this->makeArea();
        $section = $this->makeSection($area, layout: Section::LAYOUT_FULL, position: 0, previewPosition: 0);
        $renderer = $this->makeRenderer(mode: RenderMode::PREVIEW);

        $live = $renderer->render($area, new RenderContext(RenderMode::PREVIEW));
        $this->assertStringNotContainsString('cb-content-area--empty', $live);

        $section->setDeleted(true);
        $html = $renderer->render($area, new RenderContext(RenderMode::PREVIEW));
        $this->assertStringContainsString('cb-content-area--empty', $html);
        $this->assertStringContainsString('data-cb-deleted="1"', $html);
    }

    /**
     * resolveMode ignores the query param if the user is not allowed to edit.
     */
    public function testResolveModeFallsBackToPublicWhenAccessDenied(): void
    {
        $area = $this->makeArea();
        $request = new Request(['cb_preview' => '1']);
        $stack = new RequestStack();
        $stack->push($request);

        $renderer = $this->makeRendererWith($stack, new DenyAllAccessChecker());

        $this->assertSame(RenderMode::PUBLIC, $renderer->resolveMode($area));
    }

    public function testResolveModeReturnsPreviewWithGrantedAccessAndQueryParam(): void
    {
        $area = $this->makeArea();
        $request = new Request(['cb_preview' => '1']);
        $stack = new RequestStack();
        $stack->push($request);

        $renderer = $this->makeRendererWith($stack, new AllowAllAccessChecker());

        $this->assertSame(RenderMode::PREVIEW, $renderer->resolveMode($area));
    }

    public function testResolveModeReturnsPublicWithoutQueryParam(): void
    {
        $area = $this->makeArea();
        $request = new Request();
        $stack = new RequestStack();
        $stack->push($request);

        $renderer = $this->makeRendererWith($stack, new AllowAllAccessChecker());

        $this->assertSame(RenderMode::PUBLIC, $renderer->resolveMode($area));
    }

    public function testResolveModeReturnsPublicWithoutRequest(): void
    {
        $area = $this->makeArea();
        $renderer = $this->makeRendererWith(new RequestStack(), new AllowAllAccessChecker());

        $this->assertSame(RenderMode::PUBLIC, $renderer->resolveMode($area));
    }

    public function testDefaultEqualSectionSettingsAreNotEmittedToTheDom(): void
    {
        $area = $this->makeArea();
        $section = $this->makeSection($area, layout: Section::LAYOUT_FULL, position: 0, previewPosition: 0);
        $section->setPublishedSettings([
            'backgroundColor' => '#ffffff', // matches default → stripped
            'classes' => 'kept',            // not in defaults → passes through
        ]);

        $registry = new BlockTypeRegistry();
        $registry->register($this->textBlockType());

        $bgDecorator = new class () implements \ContentBlocks\Section\SectionDecoratorInterface {
            public function decorate(array $settings, Section $section): \ContentBlocks\Section\SectionDecoration
            {
                $color = $settings['backgroundColor'] ?? null;
                if (!\is_string($color)) {
                    return new \ContentBlocks\Section\SectionDecoration();
                }
                return new \ContentBlocks\Section\SectionDecoration(inlineStyles: ['background-color' => $color]);
            }
        };

        $defaults = new \ContentBlocks\Section\SectionSettingsDefaults([
            new class () implements \ContentBlocks\Section\SectionSettingsDefaultsProviderInterface {
                public function getDefaults(): array
                {
                    return ['backgroundColor' => '#ffffff'];
                }
            },
        ]);

        $renderer = new BlockRenderer(
            $this->makeTwig(['text_view.html.twig' => '']),
            new RequestStack(),
            new AllowAllAccessChecker(),
            $registry,
            new \ContentBlocks\Section\SectionDecoratorCollection([
                new \ContentBlocks\Section\BuiltInSectionDecorator(new \ContentBlocks\Section\SectionStyleRegistry()),
                $bgDecorator,
            ]),
            $defaults,
            new \ContentBlocks\Section\SectionStyleRegistry([]),
            $this->makeTranslator(),
            new \ContentBlocks\Block\BlockDecoratorCollection([]),
            new \ContentBlocks\Block\BlockDataDefaults(),
            new BlockDataResolverCollection([new CoreBlockDataResolver()]),
        );

        $html = $renderer->render($area, new RenderContext(RenderMode::PUBLIC));

        $this->assertStringNotContainsString('background-color', $html);
        $this->assertStringContainsString('kept', $html);
    }

    public function testNonDefaultSectionSettingsValuesReachTheDecorators(): void
    {
        $area = $this->makeArea();
        $section = $this->makeSection($area, layout: Section::LAYOUT_FULL, position: 0, previewPosition: 0);
        $section->setPublishedSettings(['backgroundColor' => '#ff00ff']);

        $registry = new BlockTypeRegistry();
        $registry->register($this->textBlockType());

        $bgDecorator = new class () implements \ContentBlocks\Section\SectionDecoratorInterface {
            public function decorate(array $settings, Section $section): \ContentBlocks\Section\SectionDecoration
            {
                $color = $settings['backgroundColor'] ?? null;
                if (!\is_string($color)) {
                    return new \ContentBlocks\Section\SectionDecoration();
                }
                return new \ContentBlocks\Section\SectionDecoration(inlineStyles: ['background-color' => $color]);
            }
        };

        $renderer = new BlockRenderer(
            $this->makeTwig(['text_view.html.twig' => '']),
            new RequestStack(),
            new AllowAllAccessChecker(),
            $registry,
            new \ContentBlocks\Section\SectionDecoratorCollection([$bgDecorator]),
            new \ContentBlocks\Section\SectionSettingsDefaults([
                new class () implements \ContentBlocks\Section\SectionSettingsDefaultsProviderInterface {
                    public function getDefaults(): array
                    {
                        return ['backgroundColor' => '#ffffff'];
                    }
                },
            ]),
            new \ContentBlocks\Section\SectionStyleRegistry([]),
            $this->makeTranslator(),
            new \ContentBlocks\Block\BlockDecoratorCollection([]),
            new \ContentBlocks\Block\BlockDataDefaults(),
            new BlockDataResolverCollection([new CoreBlockDataResolver()]),
        );

        $html = $renderer->render($area, new RenderContext(RenderMode::PUBLIC));

        $this->assertStringContainsString('background-color:#ff00ff', $html);
    }

    /**
     * A style preset's settings apply as the base layer under the section's
     * own settings: preset-only keys render, and the section's explicit
     * values win key-by-key.
     */
    public function testPresetSettingsMergeUnderneathSectionSettings(): void
    {
        $styleRegistry = new \ContentBlocks\Section\SectionStyleRegistry([
            new class () implements \ContentBlocks\Section\SectionStyleProviderInterface {
                public function getStyles(): array
                {
                    return [new \ContentBlocks\Section\SectionStyle(
                        'boxed',
                        'Boxed',
                        'sec--boxed',
                        ['backgroundColor' => '#111111'],
                    )];
                }
            },
        ]);

        $bgDecorator = new class () implements \ContentBlocks\Section\SectionDecoratorInterface {
            public function decorate(array $settings, Section $section): \ContentBlocks\Section\SectionDecoration
            {
                $color = $settings['backgroundColor'] ?? null;
                if (!\is_string($color)) {
                    return new \ContentBlocks\Section\SectionDecoration();
                }
                return new \ContentBlocks\Section\SectionDecoration(inlineStyles: ['background-color' => $color]);
            }
        };

        $registry = new BlockTypeRegistry();
        $registry->register($this->textBlockType());

        $makeRenderer = fn (): BlockRenderer => new BlockRenderer(
            $this->makeTwig(['text_view.html.twig' => '']),
            new RequestStack(),
            new AllowAllAccessChecker(),
            $registry,
            new \ContentBlocks\Section\SectionDecoratorCollection([
                new \ContentBlocks\Section\BuiltInSectionDecorator($styleRegistry),
                $bgDecorator,
            ]),
            new \ContentBlocks\Section\SectionSettingsDefaults([]),
            $styleRegistry,
            $this->makeTranslator(),
            new \ContentBlocks\Block\BlockDecoratorCollection([]),
            new \ContentBlocks\Block\BlockDataDefaults(),
            new BlockDataResolverCollection([new CoreBlockDataResolver()]),
        );

        // Preset alone: its class AND its settings values render.
        $area = $this->makeArea();
        $section = $this->makeSection($area, layout: Section::LAYOUT_FULL, position: 0, previewPosition: 0);
        $section->setPublishedSettings(['styleName' => 'boxed']);

        $html = $makeRenderer()->render($area, new RenderContext(RenderMode::PUBLIC));
        $this->assertStringContainsString('sec--boxed', $html);
        $this->assertStringContainsString('background-color:#111111', $html);

        // Section's own value wins over the preset's for the same key.
        $area2 = $this->makeArea();
        $section2 = $this->makeSection($area2, layout: Section::LAYOUT_FULL, position: 0, previewPosition: 0);
        $section2->setPublishedSettings(['styleName' => 'boxed', 'backgroundColor' => '#222222']);

        $html2 = $makeRenderer()->render($area2, new RenderContext(RenderMode::PUBLIC));
        $this->assertStringContainsString('sec--boxed', $html2);
        $this->assertStringContainsString('background-color:#222222', $html2);
        $this->assertStringNotContainsString('#111111', $html2);

        // Unknown preset name: no class, no crash.
        $area3 = $this->makeArea();
        $section3 = $this->makeSection($area3, layout: Section::LAYOUT_FULL, position: 0, previewPosition: 0);
        $section3->setPublishedSettings(['styleName' => 'gone']);

        $html3 = $makeRenderer()->render($area3, new RenderContext(RenderMode::PUBLIC));
        $this->assertStringNotContainsString('background-color', $html3);
    }

    public function testColumnWidthsAreEmittedAsPerColumnFlexWeights(): void
    {
        $area = $this->makeArea();
        $section = $this->makeSection($area, layout: Section::LAYOUT_TWO_COLS, position: 0, previewPosition: 0);
        $this->makeColumn($section, position: 0, previewPosition: 0);
        $this->makeColumn($section, position: 1, previewPosition: 1);
        $section->setPublishedSettings(['columnWidths' => '40,60']);

        $html = $this->makeRenderer()->render($area, new RenderContext(RenderMode::PUBLIC));

        $this->assertStringContainsString('cb-col--weighted', $html);
        $this->assertStringContainsString('--cb-col-grow: 40', $html);
        $this->assertStringContainsString('--cb-col-grow: 60', $html);
    }

    public function testRenderSectionEmitsTheSectionWrapperWithColumnWidths(): void
    {
        $area = $this->makeArea();
        $section = $this->makeSection($area, layout: Section::LAYOUT_TWO_COLS, position: 0, previewPosition: 0);
        $this->makeColumn($section, position: 0, previewPosition: 0);
        $this->makeColumn($section, position: 1, previewPosition: 1);
        $section->setDraftSettings(['columnWidths' => '40,60']);

        $html = $this->makeRenderer(mode: RenderMode::PREVIEW)->renderSection($section, new RenderContext(RenderMode::PREVIEW));

        // A single <section> wrapper carrying its preview marker + the weighted
        // columns — i.e. exactly what the builder copies onto the live nodes.
        $this->assertSame(1, substr_count($html, '<section'));
        $this->assertStringContainsString('data-cb-section-id="' . $section->getId() . '"', $html);
        $this->assertStringContainsString('cb-col--weighted', $html);
        $this->assertStringContainsString('--cb-col-grow: 40', $html);
        $this->assertStringContainsString('--cb-col-grow: 60', $html);
    }

    public function testMalformedColumnWidthsFallBackToEqualLayout(): void
    {
        $area = $this->makeArea();
        $section = $this->makeSection($area, layout: Section::LAYOUT_TWO_COLS, position: 0, previewPosition: 0);
        $this->makeColumn($section, position: 0, previewPosition: 0);
        $this->makeColumn($section, position: 1, previewPosition: 1);
        // Wrong count for a 2-column section → ignored, no weighted markup.
        $section->setPublishedSettings(['columnWidths' => '33,33,34']);

        $html = $this->makeRenderer()->render($area, new RenderContext(RenderMode::PUBLIC));

        $this->assertStringNotContainsString('cb-col--weighted', $html);
        $this->assertStringNotContainsString('--cb-col-grow', $html);
    }

    /** Byte for byte: the markup hosts styled before column styling. */
    public function testAnUnstyledColumnHasNoWrapper(): void
    {
        $area = $this->makeArea();
        $section = $this->makeSection($area, layout: Section::LAYOUT_FULL, position: 0, previewPosition: 0);
        $column = $this->makeColumn($section, position: 0, previewPosition: 0);
        $column->setPublishedSettings(['label' => 'A']);
        $this->makeBlock($column, 'text', ['title' => 'Hi']);

        $html = $this->makeRenderer()->render($area, new RenderContext(RenderMode::PUBLIC));

        $this->assertStringNotContainsString('cb-col__inner', $html);
        $this->assertMatchesRegularExpression('#<div class="cb-col cb-col--col-12"\s*>\s*<div[^>]*class="cb-block#', $html);
    }

    public function testAStyledColumnWrapsItsBlocksAndCarriesItsVariables(): void
    {
        $area = $this->makeArea();
        $section = $this->makeSection($area, layout: Section::LAYOUT_TWO_COLS, position: 0, previewPosition: 0);
        $section->setPublishedSettings(['columnWidths' => '40,60']);
        $styled = $this->makeColumn($section, position: 0, previewPosition: 0);
        $styled->setPublishedSettings(['styling' => ['backgroundColor' => '#1e293b', 'borderRadius' => ['desktop' => ['top' => 12, 'right' => 12, 'bottom' => 12, 'left' => 12, 'linked' => true]]]]);
        $this->makeBlock($styled, 'text', ['title' => 'Inside']);
        $this->makeColumn($section, position: 1, previewPosition: 1);

        $html = $this->makeRenderer()->render($area, new RenderContext(RenderMode::PUBLIC));

        $this->assertStringContainsString(
            '<div class="cb-col cb-col--col-12 cb-col--weighted cb-col--styled cb-col--bg-dark"',
            $html,
        );
        $this->assertStringContainsString('style="--cb-col-grow: 40;--cb-c-bg:#1e293b;--cb-c-radius:12px;"', $html);
        $this->assertSame(1, substr_count($html, '<div class="cb-col__inner">'));
        $this->assertMatchesRegularExpression('#<div class="cb-col__inner">\s*<div[^>]*class="cb-block[^"]*"[^>]*>\s*Inside#', $html);
    }

    public function testAColumnsDraftStylingStaysOutOfThePublicPage(): void
    {
        $area = $this->makeArea();
        $section = $this->makeSection($area, layout: Section::LAYOUT_FULL, position: 0, previewPosition: 0);
        $column = $this->makeColumn($section, position: 0, previewPosition: 0);
        $column->setDraftSettings(['styling' => ['backgroundColor' => '#1e293b']]);

        $public = $this->makeRenderer()->render($area, new RenderContext(RenderMode::PUBLIC));
        $preview = $this->makeRenderer(mode: RenderMode::PREVIEW)
            ->render($area, new RenderContext(RenderMode::PREVIEW));

        $this->assertStringNotContainsString('cb-col__inner', $public);
        $this->assertStringContainsString('cb-col__inner', $preview);
        // The builder's add button stays inside the padded box.
        $this->assertMatchesRegularExpression('#cb-col__inner">.*cb-add-block-inline.*</div></div>#s', $preview);
    }

    /**
     * If a block type defines a viewTemplate, it is included with `data` arg.
     */
    public function testATabsSectionRendersOneRadioAndLabelPerColumn(): void
    {
        $area = $this->makeArea();
        $section = $this->makeSection($area, 'tabs', 0, 0, 40);
        $section->setPublishedSettings(['display' => 'tabs']);
        $first = $this->makeColumn($section, 0, 0, 41);
        $first->setPublishedSettings(['label' => 'Overview']);
        $this->makeColumn($section, 1, 1, 42);

        $html = $this->makeRenderer()->render($area, new RenderContext(RenderMode::PUBLIC));

        $this->assertSame(2, substr_count($html, 'class="cb-tabs__radio"'));
        $this->assertMatchesRegularExpression('/id="cb-tabs-40-0"[^>]*checked>/', $html);
        $this->assertStringNotContainsString('id="cb-tabs-40-1" aria-controls="cb-tabs-40-1-panel" checked', $html);
        $this->assertStringContainsString('>Overview</label>', $html);
        // A column with no name is numbered.
        $this->assertStringContainsString('>cb.section.tabs.untitled</label>', $html);
        $this->assertStringContainsString('id="cb-tabs-40-1-panel" role="region" aria-labelledby="cb-tabs-40-1-label"', $html);
        // The nav comes after the radios and before the row: `~` needs both.
        $this->assertLessThan(strpos($html, 'cb-tabs__nav'), strrpos($html, 'cb-tabs__radio'));
        $this->assertLessThan(strpos($html, 'class="cb-row"'), strpos($html, 'cb-tabs__nav'));
    }

    public function testAnAccordionSectionPutsAToggleAndHeaderBeforeEachPanel(): void
    {
        $area = $this->makeArea();
        $section = $this->makeSection($area, 'two_cols', 0, 0, 80);
        $section->setPublishedSettings(['display' => 'accordion']);
        $this->makeColumn($section, 0, 0, 81)->setPublishedSettings(['label' => 'Shipping']);
        $this->makeColumn($section, 1, 1, 82);

        $html = $this->makeRenderer()->render($area, new RenderContext(RenderMode::PUBLIC));

        $this->assertSame(2, substr_count($html, 'class="cb-accordion__toggle"'));
        $this->assertStringNotContainsString('cb-tabs__', $html);
        $this->assertMatchesRegularExpression('/type="checkbox" class="cb-accordion__toggle" id="cb-accordion-80-0"[^>]*checked>/', $html);
        $this->assertDoesNotMatchRegularExpression('/id="cb-accordion-80-1"[^>]*checked>/', $html);
        $this->assertStringContainsString('>Shipping</label>', $html);
        $this->assertStringContainsString('>cb.section.accordion.untitled</label>', $html);
        $this->assertStringContainsString('id="cb-accordion-80-1-panel" role="region" aria-labelledby="cb-accordion-80-1-label"', $html);
        // Toggle, header, panel: siblings in that order inside the row.
        $row = strpos($html, 'class="cb-row"');
        $toggle = strpos($html, 'id="cb-accordion-80-1"');
        $header = strpos($html, 'id="cb-accordion-80-1-label"');
        $panel = strpos($html, 'id="cb-accordion-80-1-panel"');
        $this->assertTrue($row < $toggle && $toggle < $header && $header < $panel);
    }

    /** Radios plus a "none" one, and a twin header that closes the panel. */
    public function testAOneAtATimeAccordionRendersRadiosAndCloseHeaders(): void
    {
        $area = $this->makeArea();
        $section = $this->makeSection($area, 'two_cols', 0, 0, 84);
        $section->setPublishedSettings(['display' => 'accordion', 'accordionSingle' => true]);
        $this->makeColumn($section, 0, 0, 85)->setPublishedSettings(['label' => 'Shipping']);
        $this->makeColumn($section, 1, 1, 86);

        $html = $this->makeRenderer()->render($area, new RenderContext(RenderMode::PUBLIC));

        $this->assertStringNotContainsString('type="checkbox"', $html);
        $this->assertSame(3, substr_count($html, 'type="radio" class="cb-accordion__toggle'));
        $this->assertMatchesRegularExpression('/id="cb-accordion-84-none"[^>]*aria-hidden="true">/', $html);
        $this->assertMatchesRegularExpression('/name="cb-accordion-84" id="cb-accordion-84-0"[^>]*checked>/', $html);
        $this->assertSame(2, substr_count($html, 'for="cb-accordion-84-none"'));
        $this->assertMatchesRegularExpression('/cb-accordion__header--close">Shipping<\/label>/', $html);
        // The close twin sits between the header and the panel.
        $this->assertLessThan(
            strpos($html, 'id="cb-accordion-84-0-panel"'),
            strpos($html, 'for="cb-accordion-84-none"'),
        );
    }

    public function testACollapsedAccordionOpensNothing(): void
    {
        $area = $this->makeArea();
        $multi = $this->makeSection($area, 'two_cols', 0, 0, 87);
        $multi->setPublishedSettings(['display' => 'accordion', 'accordionCollapsed' => true]);
        $this->makeColumn($multi, 0, 0, 88);
        $single = $this->makeSection($area, 'two_cols', 1, 1, 89);
        $single->setPublishedSettings(['display' => 'accordion', 'accordionSingle' => true, 'accordionCollapsed' => true]);
        $this->makeColumn($single, 0, 0, 90);

        $html = $this->makeRenderer()->render($area, new RenderContext(RenderMode::PUBLIC));

        $this->assertDoesNotMatchRegularExpression('/id="cb-accordion-87-0"[^>]*checked>/', $html);
        $this->assertDoesNotMatchRegularExpression('/id="cb-accordion-89-0"[^>]*checked>/', $html);
        $this->assertMatchesRegularExpression('/id="cb-accordion-89-none"[^>]*checked>/', $html);
    }

    /** As with tabs, a column pending deletion is skipped. */
    public function testThePreviewOpensTheFirstLiveAccordionPanel(): void
    {
        $area = $this->makeArea();
        $section = $this->makeSection($area, 'two_cols', 0, 0, 90);
        $section->setDraftSettings(['display' => 'accordion']);
        $this->makeColumn($section, 0, 0, 91)->setDeleted(true);
        $this->makeColumn($section, 1, 1, 92);

        $html = $this->makeRenderer(RenderMode::PREVIEW)->render($area, new RenderContext(RenderMode::PREVIEW));

        $this->assertMatchesRegularExpression('/id="cb-accordion-90-1"[^>]*checked>/', $html);
        $this->assertDoesNotMatchRegularExpression('/id="cb-accordion-90-0"[^>]*checked>/', $html);
        $this->assertStringContainsString('cb-accordion__header cb-accordion__header--deleted', $html);
    }

    /** The headers are labels for the tab radios: no second input. */
    public function testTabsTurningIntoAnAccordionAddHeadersForTheTabRadios(): void
    {
        $area = $this->makeArea();
        $section = $this->makeSection($area, 'tabs', 0, 0, 93);
        $section->setPublishedSettings(['display' => 'tabs', 'displayMobile' => 'accordion']);
        $this->makeColumn($section, 0, 0, 94)->setPublishedSettings(['label' => 'Specs']);
        $this->makeColumn($section, 1, 1, 95);

        $html = $this->makeRenderer()->render($area, new RenderContext(RenderMode::PUBLIC));

        $this->assertSame(2, substr_count($html, 'class="cb-tabs__radio"'));
        $this->assertStringNotContainsString('cb-accordion__toggle', $html);
        $this->assertStringContainsString('<label for="cb-tabs-93-0" class="cb-accordion__header">Specs</label>', $html);
        $this->assertStringContainsString('<label for="cb-tabs-93-1" class="cb-accordion__header">cb.section.tabs.untitled</label>', $html);
        // Inside the row, each right before its panel.
        $this->assertLessThan(strpos($html, 'for="cb-tabs-93-0" class="cb-accordion__header"'), strpos($html, 'class="cb-row"'));
        $this->assertLessThan(strpos($html, 'id="cb-tabs-93-0-panel"'), strpos($html, 'for="cb-tabs-93-0" class="cb-accordion__header"'));
    }

    public function testATabStackingItsColumnTabsKeepsTheirTitlesAsHeadings(): void
    {
        $area = $this->makeArea();
        $section = $this->makeSection($area, 'tabs', 0, 0, 93);
        $section->setPublishedSettings(['tab' => true, 'display' => 'tabs']);
        $this->makeColumn($section, 0, 0, 94)->setPublishedSettings(['label' => 'Specs']);
        $this->makeColumn($section, 1, 1, 95);

        $html = $this->makeRenderer()->render($area, new RenderContext(RenderMode::PUBLIC));

        $this->assertStringContainsString('<p class="cb-col-title">Specs</p>', $html);
        $this->assertStringContainsString('<p class="cb-col-title">cb.section.tabs.untitled</p>', $html);
        // Each right before its column, inside the row.
        $this->assertLessThan(strpos($html, 'id="cb-tabs-93-0-panel"'), strpos($html, 'cb-col-title">Specs'));
        $this->assertLessThan(strpos($html, 'cb-col-title">Specs'), strpos($html, 'class="cb-row"'));
    }

    /** Beside the title, the icon says nothing: an SEO audit must not ask. */
    public function testATabIconIsHiddenFromAssistiveTechnology(): void
    {
        $area = $this->makeArea();
        $section = $this->makeSection($area, 'full', 0, 0, 93);
        $section->setPublishedSettings(['tab' => true, 'tabTitle' => 'Specs', 'tabIcon' => '/uploads/i.png']);
        $this->makeColumn($section, 0, 0, 94);

        $html = $this->makeRenderer()->render($area, new RenderContext(RenderMode::PUBLIC));

        $this->assertSame(2, substr_count($html, 'class="cb-section-tabs__icon"'));
        $this->assertSame(2, substr_count($html, 'alt="" aria-hidden="true"'));
    }

    /**
     * @return iterable<string, array{array<string, mixed>, ?string}>
     */
    public static function groupWidths(): iterable
    {
        yield 'centered with a value' => [['widthMode' => 'centered', 'maxWidth' => 900], '900px'];
        yield 'centered on the default' => [['widthMode' => 'centered'], '1100px'];
        yield 'centered with no cap' => [['widthMode' => 'centered', 'maxWidth' => 0], null];
        yield 'full width' => [['widthMode' => 'full', 'maxWidth' => 900], null];
    }

    /** @param array<string, mixed> $width */
    #[\PHPUnit\Framework\Attributes\DataProvider('groupWidths')]
    public function testATabGroupCarriesItsFirstTabsMaxWidth(array $width, ?string $expected): void
    {
        $area = $this->makeArea();
        $first = $this->makeSection($area, 'full', 0, 0, 93);
        $first->setPublishedSettings(['tab' => true] + $width);
        $this->makeColumn($first, 0, 0, 94);
        // The others' width is not the group's.
        $second = $this->makeSection($area, 'full', 1, 1, 95);
        $second->setPublishedSettings(['tab' => true, 'widthMode' => 'centered', 'maxWidth' => 500]);
        $this->makeColumn($second, 0, 0, 96);

        $html = $this->makeRenderer(defaultMaxWidth: 1100)
            ->render($area, new RenderContext(RenderMode::PUBLIC));

        $this->assertMatchesRegularExpression('/<div class="cb-section-tabs [^>]*>/', $html);
        preg_match('/<div class="cb-section-tabs [^>]*>/', $html, $m);
        if ($expected === null) {
            $this->assertStringNotContainsString('style=', $m[0]);
            $this->assertStringNotContainsString('--cb-tabs-max-w', $html);
        } else {
            $this->assertStringContainsString(' style="--cb-tabs-max-w: ' . $expected . '"', $m[0]);
        }
    }

    /** A deleted tab never leads a group: the next live one decides. */
    public function testADeletedFirstTabDoesNotSetTheGroupsWidth(): void
    {
        $area = $this->makeArea();
        $sections = [];
        foreach ([[93, 700], [95, 900], [97, 500]] as $i => [$id, $width]) {
            $sections[$i] = $this->makeSection($area, 'full', $i, $i, $id);
            $sections[$i]->setDraftSettings(['tab' => true, 'widthMode' => 'centered', 'maxWidth' => $width]);
            $this->makeColumn($sections[$i], 0, 0, $id + 1);
        }
        $sections[0]->setDeleted(true);

        $html = $this->makeRenderer(mode: RenderMode::PREVIEW)
            ->render($area, new RenderContext(RenderMode::PREVIEW));

        $this->assertSame(1, substr_count($html, '--cb-tabs-max-w'));
        $this->assertStringContainsString('data-cb-tab-group="95" style="--cb-tabs-max-w: 900px"', $html);
    }

    public function testSectionResolversChangeWhatATabShows(): void
    {
        $area = $this->makeArea();
        $section = $this->makeSection($area, 'full', 0, 0, 93);
        $section->setPublishedSettings(['tab' => true, 'tabTitle' => 'Source']);
        $this->makeColumn($section, 0, 0, 94);
        $resolver = new class () implements \ContentBlocks\Rendering\SectionSettingsResolverInterface {
            public function resolve(Section $section, RenderContext $context, array $settings): array
            {
                return ['tabTitle' => 'Traduit'] + $settings;
            }
        };

        $html = $this->makeRenderer(sectionResolvers: new \ContentBlocks\Rendering\SectionSettingsResolverCollection([$resolver]))
            ->render($area, new RenderContext(RenderMode::PUBLIC));

        $this->assertStringContainsString('Traduit', $html);
        $this->assertStringNotContainsString('Source', $html);
    }

    public function testColumnTitlesAreOnlyForATabThatStacks(): void
    {
        $area = $this->makeArea();
        $grid = $this->makeSection($area, 'two_cols', 0, 0, 96);
        $grid->setPublishedSettings(['tab' => true]);
        $this->makeColumn($grid, 0, 0, 97);
        $tabs = $this->makeSection($area, 'tabs', 1, 1, 98);
        $tabs->setPublishedSettings(['display' => 'tabs']);
        $this->makeColumn($tabs, 0, 0, 99);

        $html = $this->makeRenderer()->render($area, new RenderContext(RenderMode::PUBLIC));

        $this->assertStringNotContainsString('cb-col-title', $html);
    }

    public function testAnAccordionHeaderStaysRightBeforeItsPanel(): void
    {
        $area = $this->makeArea();
        $section = $this->makeSection($area, 'two_cols', 0, 0, 96);
        $section->setPublishedSettings(['tab' => true, 'display' => 'accordion']);
        $this->makeColumn($section, 0, 0, 97)->setPublishedSettings(['label' => 'Specs']);

        $html = $this->makeRenderer()->render($area, new RenderContext(RenderMode::PUBLIC));

        // `:checked + label + .cb-col` opens a panel: nothing in between.
        $this->assertMatchesRegularExpression(
            '#<p class="cb-col-title">Specs</p>\s*<input type="checkbox" class="cb-accordion__toggle"[^>]*>\s*<label[^>]*>Specs</label>\s*<div class="cb-col#',
            $html,
        );
    }

    public function testAGridTurningIntoAnAccordionShipsTheAccordionMarkup(): void
    {
        $area = $this->makeArea();
        $section = $this->makeSection($area, 'two_cols', 0, 0, 96);
        $section->setPublishedSettings(['displayTablet' => 'accordion', 'accordionSingle' => true]);
        $this->makeColumn($section, 0, 0, 97);
        $this->makeColumn($section, 1, 1, 98);

        $html = $this->makeRenderer()->render($area, new RenderContext(RenderMode::PUBLIC));

        $this->assertStringNotContainsString('cb-tabs__', $html);
        $this->assertMatchesRegularExpression('/id="cb-accordion-96-none"/', $html);
        $this->assertSame(2, substr_count($html, 'class="cb-accordion__header cb-accordion__header--close"'));
        $this->assertStringContainsString('id="cb-accordion-96-1-panel" role="region"', $html);
    }

    public function testASliderCarriesItsOptionsAndLoadsTheScript(): void
    {
        $area = $this->makeArea();
        $section = $this->makeSection($area, 'three_cols', 0, 0, 99);
        $section->setPublishedSettings([
            'displayMobile' => 'slider',
            'sliderControls' => 'dots',
            'sliderAutoplay' => 5,
        ]);
        $this->makeColumn($section, 0, 0);
        $grid = $this->makeSection($area, 'full', 1, 1);
        $this->makeColumn($grid, 0, 0);

        $html = $this->makeRenderer()->render($area, new RenderContext(RenderMode::PUBLIC));

        $this->assertSame(1, substr_count($html, 'data-cb-slider='));
        $this->assertStringContainsString('&quot;controls&quot;:&quot;dots&quot;,&quot;autoplay&quot;:5,&quot;loop&quot;:false', $html);
        $this->assertStringContainsString('&quot;previous&quot;:&quot;cb.slider.previous&quot;', $html);
        $this->assertStringContainsString('&quot;pause&quot;:&quot;cb.slider.pause&quot;', $html);
        $this->assertSame(1, substr_count($html, 'src="/_route/content_blocks_asset_slider"'));
    }

    public function testAContinuousSliderPassesItsSpeedToTheScript(): void
    {
        $area = $this->makeArea();
        $section = $this->makeSection($area, 'two_cols', 0, 0, 98);
        $section->setPublishedSettings([
            'display' => 'slider',
            'sliderContinuous' => true,
            'sliderSpeed' => 30,
            'sliderIndicator' => 'counter',
        ]);
        $this->makeColumn($section, 0, 0);

        $html = $this->makeRenderer()->render($area, new RenderContext(RenderMode::PUBLIC));

        $this->assertStringContainsString('&quot;loop&quot;:false,&quot;continuous&quot;:30', $html);
        $this->assertStringContainsString('&quot;counter&quot;:&quot;cb.slider.counter&quot;', $html);
    }

    public function testAPageWithoutSliderLoadsNoScript(): void
    {
        $area = $this->makeArea();
        $this->makeColumn($this->makeSection($area, 'full', 0, 0), 0, 0);

        $public = $this->makeRenderer()->render($area, new RenderContext(RenderMode::PUBLIC));
        $builder = $this->makeRenderer(RenderMode::PREVIEW)->render($area, new RenderContext(RenderMode::PREVIEW));

        $this->assertStringNotContainsString('content_blocks_asset_slider', $public);
        // The builder can turn a section into a slider in place.
        $this->assertStringContainsString('content_blocks_asset_slider', $builder);
    }

    public function testAnAnchorIsTheSectionIdAndOnlyItsFirstUseKeepsIt(): void
    {
        $area = $this->makeArea();
        foreach (['pricing', 'pricing', '"><x', 'faq'] as $i => $anchor) {
            $section = $this->makeSection($area, 'full', $i, $i, 200 + $i);
            $section->setPublishedSettings(['anchor' => $anchor]);
            $this->makeColumn($section, 0, 0);
        }

        $html = $this->makeRenderer(builtInDecorator: true)->render($area, new RenderContext(RenderMode::PUBLIC));

        // A duplicated section keeps its anchor: the first in the page wins.
        $this->assertSame(1, substr_count($html, 'id="pricing"'));
        $this->assertSame(1, substr_count($html, 'id="faq"'));
        $this->assertStringNotContainsString('<x', $html);
    }

    public function testAPageWithTabsLinksThePanelsScriptButNotTheBuilder(): void
    {
        $area = $this->makeArea();
        $section = $this->makeSection($area, 'two_cols', 0, 0);
        $section->setPublishedSettings(['display' => 'tabs']);
        $section->setDraftSettings(['display' => 'tabs']);
        $this->makeColumn($section, 0, 0);

        $public = $this->makeRenderer()->render($area, new RenderContext(RenderMode::PUBLIC));
        $builder = $this->makeRenderer(RenderMode::PREVIEW)->render($area, new RenderContext(RenderMode::PREVIEW));

        $this->assertSame(1, substr_count($public, 'src="/_route/content_blocks_asset_panels"'));
        $this->assertStringNotContainsString('content_blocks_asset_panels', $builder);
    }

    public function testAGridPageLinksNoPanelsScript(): void
    {
        $area = $this->makeArea();
        $this->makeColumn($this->makeSection($area, 'full', 0, 0), 0, 0);

        $html = $this->makeRenderer()->render($area, new RenderContext(RenderMode::PUBLIC));

        $this->assertStringNotContainsString('content_blocks_asset_panels', $html);
    }

    public function testAConfiguredGutterIsAClassAndAVariableOnTheArea(): void
    {
        $area = $this->makeArea();
        $this->makeColumn($this->makeSection($area, 'full', 0, 0), 0, 0);

        $with = $this->makeRenderer(gutter: '1.5rem')->render($area, new RenderContext(RenderMode::PUBLIC));
        $without = $this->makeRenderer()->render($area, new RenderContext(RenderMode::PUBLIC));
        $unsafe = $this->makeRenderer(gutter: '1rem;}x{')->render($area, new RenderContext(RenderMode::PUBLIC));

        $this->assertStringContainsString('cb-content-area--gutter" style="--cb-gutter-default:1.5rem"', $with);
        $this->assertStringNotContainsString('cb-content-area--gutter', $without);
        $this->assertStringNotContainsString('cb-content-area--gutter', $unsafe);
    }

    public function testSectionRanksBecomeOrderVariablesOnEverySibling(): void
    {
        $area = $this->makeArea();
        $first = $this->makeSection($area, 'full', 0, 0, 301);
        $second = $this->makeSection($area, 'full', 1, 1, 302);
        $first->setPublishedSettings(['_order' => ['mobile' => 1]]);
        $second->setPublishedSettings(['_order' => ['mobile' => 0]]);
        $this->makeColumn($first, 0, 0);
        $this->makeColumn($second, 0, 0);

        $html = $this->makeRenderer()->render($area, new RenderContext(RenderMode::PUBLIC));

        $this->assertStringContainsString('class="cb-content-area cb-content-area--ordered"', $html);
        $this->assertStringContainsString('style="--cb-order-m:1;"', $html);
        $this->assertStringContainsString('style="--cb-order-m:0;"', $html);
    }

    /** Ranks are content like any other: the page keeps the published ones. */
    public function testThePublicPageReadsPublishedRanksAndThePreviewDraftOnes(): void
    {
        $area = $this->makeArea();
        $section = $this->makeSection($area, 'full', 0, 0);
        $column = $this->makeColumn($section, 0, 0);
        $this->makeBlock($column, 'text', ['title' => 'A'], ['title' => 'A', '_order' => ['tablet' => 1]], 0, 0, 311);
        $this->makeBlock($column, 'text', ['title' => 'B'], ['title' => 'B', '_order' => ['tablet' => 0]], 1, 1, 312);

        $public = $this->makeRenderer()->render($area, new RenderContext(RenderMode::PUBLIC));
        $preview = $this->makeRenderer(RenderMode::PREVIEW)->render($area, new RenderContext(RenderMode::PREVIEW));

        $this->assertStringNotContainsString('--cb-order-', $public);
        $this->assertStringNotContainsString('cb-content-area--ordered', $public);
        $this->assertMatchesRegularExpression('/data-cb-block-id="311"[^>]*style="--cb-order-t:1;"/s', $preview);
        $this->assertMatchesRegularExpression('/data-cb-block-id="312"[^>]*style="--cb-order-t:0;"/s', $preview);
        // Blocks ordered, sections not: the area stays a plain block box.
        $this->assertStringNotContainsString('cb-content-area--ordered', $preview);
    }

    /** A hot-swapped node must carry the same variables as a full render. */
    public function testRenderingOneSectionOrBlockKeepsItsOrderVariables(): void
    {
        $area = $this->makeArea();
        $top = $this->makeSection($area, 'full', 0, 0, 321);
        $bottom = $this->makeSection($area, 'full', 1, 1, 322);
        $bottom->setDraftSettings(['_order' => ['mobile' => 0]]);
        $column = $this->makeColumn($top, 0, 0);
        $this->makeColumn($bottom, 0, 0);
        $this->makeBlock($column, 'text', null, ['title' => 'A', '_order' => ['mobile' => 1]], 0, 0, 323);
        $block = $this->makeBlock($column, 'text', null, ['title' => 'B', '_order' => ['mobile' => 0]], 1, 1, 324);

        $renderer = $this->makeRenderer(RenderMode::PREVIEW);
        $section = $renderer->renderSection($top, new RenderContext(RenderMode::PREVIEW));
        $single = $renderer->renderBlock($block, new RenderContext(RenderMode::PREVIEW));

        // Unranked and first on desktop, so first on mobile too.
        $this->assertMatchesRegularExpression('/data-cb-section-id="321"[^>]*style="--cb-order-m:0;"/s', $section);
        $this->assertStringContainsString('style="--cb-order-m:0;"', $single);
    }

    /** A resolver (the i18n package's) decides the title a tab renders. */
    public function testAColumnSettingsResolverRewritesTheTabTitle(): void
    {
        $area = $this->makeArea();
        $section = $this->makeSection($area, 'tabs', 0, 0, 70);
        $section->setPublishedSettings(['display' => 'tabs']);
        $this->makeColumn($section, 0, 0, 71)->setPublishedSettings(['label' => 'Détails']);

        $resolver = new class () implements \ContentBlocks\Rendering\ColumnSettingsResolverInterface {
            public ?RenderContext $seen = null;

            public function resolve(Column $column, RenderContext $context, array $settings): array
            {
                $this->seen = $context;

                return ['label' => 'Details'] + $settings;
            }
        };

        $renderer = $this->makeRenderer(
            columnResolvers: new \ContentBlocks\Rendering\ColumnSettingsResolverCollection([$resolver]),
        );

        $html = $renderer->render($area, RenderContext::forPublic('en'));

        $this->assertStringContainsString('>Details</label>', $html);
        $this->assertSame('en', $resolver->seen?->locale);
    }

    public function testAGridSectionHasNoTabMarkup(): void
    {
        $area = $this->makeArea();
        $section = $this->makeSection($area, 'two_cols', 0, 0);
        $this->makeColumn($section, 0, 0)->setPublishedSettings(['label' => 'Unused']);

        $html = $this->makeRenderer()->render($area, new RenderContext(RenderMode::PUBLIC));

        $this->assertStringNotContainsString('cb-tabs__', $html);
        $this->assertStringNotContainsString('cb-accordion__', $html);
        $this->assertStringNotContainsString('role="region"', $html);
    }

    /** The builder shows the draft; the page keeps the published twins. */
    public function testPublicReadsThePublishedPresetAndLabelPreviewTheDraft(): void
    {
        $area = $this->makeArea();
        $section = $this->makeSection($area, 'tabs', 0, 0, 50);
        $section->setPublishedSettings(['display' => 'tabs']);
        $column = $this->makeColumn($section, 0, 0, 51);
        $column->setPreset('col-12');
        $column->publish();
        $column->setPublishedSettings(['label' => 'Live']);
        $column->setPreset('col-6');
        $column->setDraftSettings(['label' => 'Draft']);

        $public = $this->makeRenderer()->render($area, new RenderContext(RenderMode::PUBLIC));
        $preview = $this->makeRenderer(RenderMode::PREVIEW)->render($area, new RenderContext(RenderMode::PREVIEW));

        $this->assertStringContainsString('cb-col--col-12', $public);
        $this->assertStringContainsString('>Live</label>', $public);
        $this->assertStringContainsString('cb-col--col-6', $preview);
        $this->assertStringContainsString('>Draft</label>', $preview);
    }

    /** The builder keeps a deleted column in the DOM: open a live tab. */
    public function testThePreviewOpensTheFirstLiveTab(): void
    {
        $area = $this->makeArea();
        $section = $this->makeSection($area, 'tabs', 0, 0, 60);
        $section->setDraftSettings(['display' => 'tabs']);
        $this->makeColumn($section, 0, 0, 61)->setDeleted(true);
        $this->makeColumn($section, 1, 1, 62);

        $html = $this->makeRenderer(RenderMode::PREVIEW)->render($area, new RenderContext(RenderMode::PREVIEW));

        $this->assertMatchesRegularExpression('/id="cb-tabs-60-1"[^>]*checked>/', $html);
        $this->assertDoesNotMatchRegularExpression('/id="cb-tabs-60-0"[^>]*checked>/', $html);
        $this->assertStringContainsString('cb-tabs__tab cb-tabs__tab--deleted', $html);
    }

    public function testBlockViewTemplateIsIncluded(): void
    {
        $area = $this->makeArea();
        $section = $this->makeSection($area, layout: Section::LAYOUT_FULL, position: 0, previewPosition: 0);
        $column = $this->makeColumn($section, position: 0, previewPosition: 0);
        $this->makeBlock($column, type: 'custom', publishedData: ['title' => 'Hello'], position: 0, previewPosition: 0, id: 77);

        $registry = new BlockTypeRegistry();
        $registry->register(new class () extends AbstractBlockType {
            public function getType(): string
            {
                return 'custom';
            }
            public function getLabel(): string
            {
                return 'Custom';
            }
            public function buildForm(FormBuilderInterface $builder, array $data): void
            {
            }
            public function getDefaultData(): array
            {
                return [];
            }
            public function getViewTemplate(): ?string
            {
                return '@TestRender/custom_block.html.twig';
            }
        });

        $renderer = new BlockRenderer(
            $this->makeTwig(extraTemplates: ['custom_block.html.twig' => '<p class="cb-custom" id="b{{ block_id }}">Custom: {{ data.title }}</p>']),
            new RequestStack(),
            new AllowAllAccessChecker(),
            $registry,
            new \ContentBlocks\Section\SectionDecoratorCollection([]),
            new \ContentBlocks\Section\SectionSettingsDefaults([]),
            new \ContentBlocks\Section\SectionStyleRegistry([]),
            $this->makeTranslator(),
            new \ContentBlocks\Block\BlockDecoratorCollection([]),
            new \ContentBlocks\Block\BlockDataDefaults(),
            new BlockDataResolverCollection([new CoreBlockDataResolver()]),
        );

        $html = $renderer->render($area, new RenderContext(RenderMode::PUBLIC));

        // The view also gets the block id, for anchors and ARIA ids.
        $this->assertStringContainsString('<p class="cb-custom" id="b77">Custom: Hello</p>', $html);
    }

    // ---------- The render cache ----------

    /**
     * A page of a cached block and an uncached one whose view prints a value
     * the test moves between requests.
     *
     * @param list<RenderCacheKeyPartInterface> $keyParts
     *
     * @return array{
     *     ContentArea,
     *     BlockRenderer,
     *     CachingBlockRenderer,
     *     \stdClass,
     *     \Symfony\Component\Cache\Adapter\TagAwareAdapter,
     *     RenderCacheTags,
     * }
     */
    private function renderCacheFixture(bool $markers = true, array $keyParts = [], bool $blockGone = false): array
    {
        $area = $this->makeArea(5);
        $section = $this->makeSection($area, Section::LAYOUT_FULL, 0, 0);
        $column = $this->makeColumn($section, 0, 0);
        $this->makeBlock($column, 'still', ['title' => 'Kept'], position: 0, previewPosition: 0, id: 51);
        $live = $this->makeBlock($column, 'live', ['title' => 'Hi'], position: 1, previewPosition: 1, id: 52);
        $area->markPublished(new \DateTimeImmutable());

        $visit = new \stdClass();
        $visit->n = 1;
        $registry = new BlockTypeRegistry();
        foreach (['still' => false, 'live' => true] as $type => $uncached) {
            $registry->register($uncached
                ? new class ($type) extends AbstractBlockType implements UncachedBlockInterface {
                    public function __construct(private string $t)
                    {
                    }
                    public function getType(): string
                    {
                        return $this->t;
                    }
                    public function getLabel(): string
                    {
                        return $this->t;
                    }
                    public function buildForm(FormBuilderInterface $builder, array $data): void
                    {
                    }
                    public function getDefaultData(): array
                    {
                        return [];
                    }
                    public function getViewTemplate(): ?string
                    {
                        return '@TestRender/' . $this->t . '.html.twig';
                    }
                }
                : new class ($type) extends AbstractBlockType {
                    public function __construct(private string $t)
                    {
                    }
                    public function getType(): string
                    {
                        return $this->t;
                    }
                    public function getLabel(): string
                    {
                        return $this->t;
                    }
                    public function buildForm(FormBuilderInterface $builder, array $data): void
                    {
                    }
                    public function getDefaultData(): array
                    {
                        return [];
                    }
                    public function getViewTemplate(): ?string
                    {
                        return '@TestRender/' . $this->t . '.html.twig';
                    }
                });
        }

        $twig = $this->makeTwig([
            // Prints nothing: what the page shows is unchanged.
            'still.html.twig' => '<p>{{ data.title }} {{ visit() }}</p>'
                . '{{ cb_cache_tag("catalog", cb_cache_area_tag(9)) }}',
            // The section is the lead one: a redrawn hole keeps it.
            'live.html.twig' => '<p>{{ data.title }}, visitor {{ visit() }}'
                . '{{ block.aboveFold ? " (lead)" }}</p>',
        ]);
        $twig->addFunction(new \Twig\TwigFunction('visit', static fn (): int => $visit->n));
        $pool = new \Symfony\Component\Cache\Adapter\TagAwareAdapter(new \Symfony\Component\Cache\Adapter\ArrayAdapter());
        $tags = new RenderCacheTags($pool);
        $twig->addExtension(new \ContentBlocks\Twig\RenderCacheExtension($tags));
        $renderer = new BlockRenderer(
            $twig,
            new RequestStack(),
            new AllowAllAccessChecker(),
            $registry,
            new \ContentBlocks\Section\SectionDecoratorCollection([]),
            new \ContentBlocks\Section\SectionSettingsDefaults([]),
            new \ContentBlocks\Section\SectionStyleRegistry([]),
            $this->makeTranslator(),
            new \ContentBlocks\Block\BlockDecoratorCollection([]),
            new \ContentBlocks\Block\BlockDataDefaults(),
            new BlockDataResolverCollection([new CoreBlockDataResolver()]),
        );

        $inner = $markers ? $renderer : new class ($renderer) implements \ContentBlocks\Rendering\BlockRendererInterface {
            public function __construct(private BlockRenderer $r)
            {
            }
            public function render(ContentArea $area, ?RenderContext $context = null): string
            {
                // A host renderer: it knows nothing of the markers.
                return $this->r->render($area, new RenderContext($context?->mode, $context?->locale));
            }
            public function resolveMode(ContentArea $area): RenderMode
            {
                return RenderMode::PUBLIC;
            }
            public function renderBlock(Block $block, ?RenderContext $context = null): string
            {
                return '';
            }
            public function renderSection(Section $section, ?RenderContext $context = null): string
            {
                return '';
            }
        };

        $em = $this->createMock(\Doctrine\ORM\EntityManagerInterface::class);

        $caching = new CachingBlockRenderer(
            $inner,
            $renderer,
            $pool,
            $em,
            $registry,
            new RequestStack(),
            $keyParts,
            loadBlocks: static fn (array $ids): array => $blockGone ? [] : [$live],
            tags: $tags,
        );

        return [$area, $renderer, $caching, $visit, $pool, $tags];
    }

    // The point of the cache: what it serves is what a render would give.
    public function testACachedPageIsTheRenderByteForByteWithItsUncachedBlockRedone(): void
    {
        [$area, $renderer, $caching, $visit] = $this->renderCacheFixture();
        $public = new RenderContext(RenderMode::PUBLIC);

        $first = $caching->render($area, $public);
        $this->assertSame($renderer->render($area, $public), $first);
        $this->assertStringNotContainsString('cb-uncached', $first);

        $visit->n = 2;
        $second = $caching->render($area, $public);

        $this->assertStringContainsString('Kept 1', $second);
        $this->assertStringContainsString('Hi, visitor 2 (lead)', $second);
        $this->assertSame(
            str_replace('Kept 2', 'Kept 1', $renderer->render($area, $public)),
            $second,
        );
    }

    public function testAPublishRendersAgain(): void
    {
        [$area, , $caching, $visit] = $this->renderCacheFixture();
        $public = new RenderContext(RenderMode::PUBLIC);

        $caching->render($area, $public);
        $visit->n = 2;
        $this->assertStringContainsString('Kept 1', $caching->render($area, $public));

        $area->markPublished(new \DateTimeImmutable());
        $this->assertStringContainsString('Kept 2', $caching->render($area, $public));
    }

    public function testEachLanguageIsCachedApart(): void
    {
        [$area, , $caching, $visit] = $this->renderCacheFixture();

        $caching->render($area, new RenderContext(RenderMode::PUBLIC, 'fr'));
        $visit->n = 2;

        $this->assertStringContainsString('Kept 1', $caching->render($area, new RenderContext(RenderMode::PUBLIC, 'fr')));
        $this->assertStringContainsString('Kept 2', $caching->render($area, new RenderContext(RenderMode::PUBLIC, 'en')));
    }

    public function testThePreviewIsNeverCached(): void
    {
        [$area, , $caching, $visit] = $this->renderCacheFixture();
        $preview = new RenderContext(RenderMode::PREVIEW);

        $caching->render($area, $preview);
        $visit->n = 2;

        $this->assertStringContainsString('Kept 2', $caching->render($area, $preview));
    }

    // A renderer that draws no markers would freeze the uncached block.
    public function testNothingIsStoredWhenTheMarkersAreMissing(): void
    {
        [$area, , $caching, $visit] = $this->renderCacheFixture(markers: false);
        $public = new RenderContext(RenderMode::PUBLIC);

        $caching->render($area, $public);
        $visit->n = 2;

        $this->assertStringContainsString('Kept 2', $caching->render($area, $public));
    }

    // Only a write outside Publish removes a block: render the page whole.
    public function testAMissingUncachedBlockFallsBackToAFullRender(): void
    {
        [$area, , $caching, $visit] = $this->renderCacheFixture(blockGone: true);
        $public = new RenderContext(RenderMode::PUBLIC);

        $caching->render($area, $public);
        $visit->n = 2;

        $this->assertStringContainsString('Kept 2', $caching->render($area, $public));
    }

    public function testAHostKeyPartSplitsTheCache(): void
    {
        $currency = new class () implements RenderCacheKeyPartInterface {
            public string $value = 'EUR';
            public function keyPart(ContentArea $area, RenderContext $context): string
            {
                return $this->value;
            }
        };
        [$area, , $caching, $visit] = $this->renderCacheFixture(keyParts: [$currency]);
        $public = new RenderContext(RenderMode::PUBLIC);

        $caching->render($area, $public);
        $visit->n = 2;
        $this->assertStringContainsString('Kept 1', $caching->render($area, $public));

        $currency->value = 'USD';
        $this->assertStringContainsString('Kept 2', $caching->render($area, $public));
    }

    public function testPublishingFreesTheAreasOldRenders(): void
    {
        [$area, , $caching, , $pool] = $this->renderCacheFixture();
        $caching->render($area, new RenderContext(RenderMode::PUBLIC));
        // No request, no locale, no build token: three empty parts.
        $key = 'cb_area.5.r1.' . hash('xxh128', "\0\0");
        $this->assertTrue($pool->hasItem($key));

        $invalidator = new \ContentBlocks\Rendering\Cache\RenderCacheInvalidator($pool);
        $invalidator(new \ContentBlocks\Event\AfterContentAreaPublishEvent(
            $area,
            \ContentBlocks\Publishing\PublishContext::everything(),
        ));

        $this->assertFalse($pool->hasItem($key));
    }

    // A catalogue sync: the host invalidates what its views tagged.
    public function testATagAViewAddedFreesThePage(): void
    {
        [$area, , $caching, $visit, , $tags] = $this->renderCacheFixture();
        $public = new RenderContext(RenderMode::PUBLIC);

        $caching->render($area, $public);
        $visit->n = 2;
        $this->assertTrue($tags->invalidate('something_else'));
        $this->assertStringContainsString('Kept 1', $caching->render($area, $public));

        $this->assertTrue($tags->invalidate('catalog'));
        $this->assertStringContainsString('Kept 2', $caching->render($area, $public));
    }

    // A carousel of pages: publishing a page it shows renders it again.
    public function testPublishingAnAreaTheRenderReadFreesIt(): void
    {
        [$area, , $caching, $visit, $pool] = $this->renderCacheFixture();
        $public = new RenderContext(RenderMode::PUBLIC);

        $caching->render($area, $public);
        $visit->n = 2;

        $invalidator = new \ContentBlocks\Rendering\Cache\RenderCacheInvalidator($pool);
        $invalidator(new \ContentBlocks\Event\AfterContentAreaPublishEvent(
            $this->makeArea(9),
            \ContentBlocks\Publishing\PublishContext::everything(),
        ));

        $this->assertStringContainsString('Kept 2', $caching->render($area, $public));
    }

    // ---------- CSS and JS a block declares ----------

    public function testThePublicPageLinksWhatItsBlocksDeclareEachOnce(): void
    {
        $html = $this->renderWithAssets([['carousel' => true], ['carousel' => true]]);

        $this->assertSame(1, substr_count($html, '<link rel="stylesheet" href="/map.css">'));
        $this->assertSame(1, substr_count($html, '<script defer src="/legacy.js"></script>'));
        $this->assertSame(1, substr_count($html, '<script type="module" src="/carousel.js"></script>'));
    }

    // The data decides: a gallery shown as a grid needs no carousel JS.
    public function testWhatIsLinkedFollowsTheBlocksData(): void
    {
        $html = $this->renderWithAssets([['carousel' => false]]);

        $this->assertStringContainsString('href="/map.css"', $html);
        $this->assertStringNotContainsString('/carousel.js', $html);
    }

    // A block type without the interface: the page is what it was.
    public function testAPageWithoutSuchBlocksLinksNothingMore(): void
    {
        $html = $this->renderWithAssets([]);

        $this->assertStringNotContainsString('/map.css', $html);
        $this->assertStringNotContainsString('<script defer', $html);
    }

    // The overlay reads this to link a hot-inserted block's assets.
    public function testAPreviewFragmentCarriesItsBlocksAssets(): void
    {
        $html = $this->renderWithAssets([['carousel' => true]], RenderMode::PREVIEW, single: true);

        $this->assertSame(1, preg_match('/data-cb-assets="([^"]+)"/', $html, $m));
        $this->assertSame([
            'stylesheets' => ['/map.css'],
            'scripts' => ['/legacy.js'],
            'modules' => ['/carousel.js'],
        ], json_decode(html_entity_decode($m[1]), true));
    }

    // A full page links them at page level: no per-block list to consume
    // Encore's per-request dedupe first.
    public function testAFullPreviewRenderCarriesNoPerBlockList(): void
    {
        $html = $this->renderWithAssets([['carousel' => true]], RenderMode::PREVIEW);

        $this->assertStringContainsString('href="/map.css"', $html);
        $this->assertStringNotContainsString('data-cb-assets', $html);
    }

    public function testThePublicMarkupOfABlockCarriesNoAssetList(): void
    {
        $html = $this->renderWithAssets([['carousel' => true]]);

        $this->assertStringNotContainsString('data-cb-assets', $html);
    }

    /**
     * Blocks of type `map` (declaring assets) for each $data given, plus
     * one `plain` block declaring none.
     *
     * @param list<array<string, mixed>> $maps
     */
    private function renderWithAssets(array $maps, RenderMode $mode = RenderMode::PUBLIC, bool $single = false): string
    {
        $area = $this->makeArea();
        $section = $this->makeSection($area, layout: Section::LAYOUT_FULL, position: 0, previewPosition: 0);
        $column = $this->makeColumn($section, position: 0, previewPosition: 0);
        $this->makeBlock($column, type: 'plain', publishedData: ['x' => 1], draftData: ['x' => 1], position: 0, previewPosition: 0);
        foreach ($maps as $i => $data) {
            $this->makeBlock($column, type: 'map', publishedData: $data, draftData: $data, position: $i + 1, previewPosition: $i + 1);
        }

        $registry = new BlockTypeRegistry();
        $registry->register(new class () extends AbstractBlockType implements \ContentBlocks\BlockType\BlockAssetsInterface {
            public function getType(): string
            {
                return 'map';
            }
            public function getLabel(): string
            {
                return 'Map';
            }
            public function buildForm(FormBuilderInterface $builder, array $data): void
            {
            }
            public function getDefaultData(): array
            {
                return [];
            }
            public function assets(array $data): \ContentBlocks\BlockType\BlockAssets
            {
                return new \ContentBlocks\BlockType\BlockAssets(
                    stylesheets: ['/map.css'],
                    scripts: ['/legacy.js'],
                    modules: ($data['carousel'] ?? false) ? ['/carousel.js'] : [],
                );
            }
        });
        $registry->register(new class () extends AbstractBlockType {
            public function getType(): string
            {
                return 'plain';
            }
            public function getLabel(): string
            {
                return 'Plain';
            }
            public function buildForm(FormBuilderInterface $builder, array $data): void
            {
            }
            public function getDefaultData(): array
            {
                return [];
            }
        });

        $renderer = new BlockRenderer(
            $this->makeTwig(),
            new RequestStack(),
            new AllowAllAccessChecker(),
            $registry,
            new \ContentBlocks\Section\SectionDecoratorCollection([]),
            new \ContentBlocks\Section\SectionSettingsDefaults([]),
            new \ContentBlocks\Section\SectionStyleRegistry([]),
            $this->makeTranslator(),
            new \ContentBlocks\Block\BlockDecoratorCollection([]),
            new \ContentBlocks\Block\BlockDataDefaults(),
            new BlockDataResolverCollection([new CoreBlockDataResolver()]),
        );

        if ($single) {
            $last = $column->getBlocks()->last();
            self::assertInstanceOf(Block::class, $last);

            return $renderer->renderBlock($last, new RenderContext($mode));
        }

        return $renderer->render($area, new RenderContext($mode));
    }

    // ---------- what a block view receives ----------

    // ---------- The first section loads its images first ----------

    public function testOnlyTheFirstSectionsBlocksAreAboveTheFold(): void
    {
        [$renderer, $area] = $this->leadFixture();

        $html = $renderer->render($area, new RenderContext(RenderMode::PUBLIC));

        $this->assertStringContainsString('<i>1:lead</i>', $html);
        $this->assertStringContainsString('<i>2:rest</i>', $html);
    }

    public function testASectionPendingDeletionHandsTheLeadOnInThePreview(): void
    {
        [$renderer, $area, $first] = $this->leadFixture();
        $first->setDeleted(true);

        $html = $renderer->render($area, new RenderContext(RenderMode::PREVIEW));

        $this->assertStringContainsString('<i>2:lead</i>', $html);
    }

    // A hot-swapped fragment must be byte-identical to its in-page form.
    public function testAFragmentKnowsWhetherItLeadsThePage(): void
    {
        [$renderer, , , $blocks] = $this->leadFixture();
        $context = new RenderContext(RenderMode::PREVIEW);

        $this->assertStringContainsString('<i>1:lead</i>', $renderer->renderBlock($blocks[0], $context));
        $this->assertStringContainsString('<i>2:rest</i>', $renderer->renderBlock($blocks[1], $context));
        $this->assertStringContainsString('<i>2:rest</i>', $renderer->renderSection($blocks[1]->getColumn()->getSection(), $context));
    }

    public function testTheFirstSectionsBackgroundImageIsPreloaded(): void
    {
        [$renderer, $area] = $this->leadFixture(backgroundImage: true);

        $html = $renderer->render($area, new RenderContext(RenderMode::PUBLIC));

        $this->assertSame(1, substr_count($html, 'rel="preload"'));
        $this->assertStringContainsString('<link rel="preload" as="image" href="/bg-1.jpg" fetchpriority="high">', $html);
    }

    public function testNoBackgroundImageNoPreload(): void
    {
        [$renderer, $area] = $this->leadFixture();

        $this->assertStringNotContainsString('rel="preload"', $renderer->render($area, new RenderContext(RenderMode::PUBLIC)));
    }

    /** @return array{BlockRenderer, ContentArea, Section, list<Block>} */
    private function leadFixture(bool $backgroundImage = false): array
    {
        $area = $this->makeArea();
        $sections = [];
        $blocks = [];
        foreach ([1, 2] as $n) {
            $section = $this->makeSection($area, layout: Section::LAYOUT_FULL, position: $n, previewPosition: $n, id: $n);
            $column = $this->makeColumn($section, position: 0, previewPosition: 0);
            $blocks[] = $this->makeBlock($column, type: 'lead', publishedData: ['n' => $n], draftData: ['n' => $n], position: 0, previewPosition: 0, id: $n);
            $sections[] = $section;
        }

        $registry = new BlockTypeRegistry();
        $registry->register(new class () extends AbstractBlockType {
            public function getType(): string
            {
                return 'lead';
            }
            public function getLabel(): string
            {
                return 'Lead';
            }
            public function buildForm(FormBuilderInterface $builder, array $data): void
            {
            }
            public function getDefaultData(): array
            {
                return [];
            }
            public function getViewTemplate(): ?string
            {
                return '@TestRender/lead.html.twig';
            }
        });

        $decorators = $backgroundImage ? [new class () implements \ContentBlocks\Section\SectionDecoratorInterface {
            public function decorate(array $settings, Section $section): \ContentBlocks\Section\SectionDecoration
            {
                return new \ContentBlocks\Section\SectionDecoration(
                    inlineStyles: ['--cb-s-bg-img' => 'url("/bg-' . $section->getId() . '.jpg")'],
                );
            }
        }] : [];

        $renderer = new BlockRenderer(
            $this->makeTwig(extraTemplates: ['lead.html.twig' => '<i>{{ data.n }}:{{ block.aboveFold ? "lead" : "rest" }}</i>']),
            new RequestStack(),
            new AllowAllAccessChecker(),
            $registry,
            new \ContentBlocks\Section\SectionDecoratorCollection($decorators),
            new \ContentBlocks\Section\SectionSettingsDefaults([]),
            new \ContentBlocks\Section\SectionStyleRegistry([]),
            $this->makeTranslator(),
            new \ContentBlocks\Block\BlockDecoratorCollection([]),
            new \ContentBlocks\Block\BlockDataDefaults(),
            new BlockDataResolverCollection([new CoreBlockDataResolver()]),
        );

        return [$renderer, $area, $sections[0], $blocks];
    }

    private const VIEW_PROBE = '<p class="probe">{{ block.id }}|{{ block.type }}|'
        . '{{ context.mode.value }}|{{ context.locale ?? "none" }}|'
        . '{{ context.preview ? "preview" : "" }}{{ context.public ? "public" : "" }}</p>';

    public function testAViewReadsItsBlockAndThePublicContext(): void
    {
        $html = $this->renderProbe(new RenderContext(RenderMode::PUBLIC, 'de'));

        $this->assertStringContainsString('<p class="probe">77|probe|public|de|public</p>', $html);
    }

    public function testAViewKnowsItIsRenderedInThePreview(): void
    {
        $html = $this->renderProbe(new RenderContext(RenderMode::PREVIEW, 'de'));

        $this->assertStringContainsString('<p class="probe">77|probe|preview|de|preview</p>', $html);
    }

    // The mode is pinned before any view runs, even if the caller left it open.
    public function testTheModeAViewReadsIsNeverOpen(): void
    {
        $html = $this->renderProbe(new RenderContext(locale: 'de'));

        $this->assertStringContainsString('|public|de|public</p>', $html);
    }

    // A caller leaving the locale open: the request's, which the page uses.
    public function testAnOpenLocaleIsTheRequests(): void
    {
        $stack = new RequestStack();
        $request = Request::create('/');
        $request->setLocale('es');
        $stack->push($request);

        $html = $this->renderProbe(new RenderContext(RenderMode::PUBLIC), $stack);

        $this->assertStringContainsString('|public|es|public</p>', $html);
    }

    public function testWithNoRequestAnOpenLocaleStaysOpen(): void
    {
        $html = $this->renderProbe(new RenderContext(RenderMode::PUBLIC));

        $this->assertStringContainsString('|public|none|public</p>', $html);
    }

    // The builder hot-swaps this fragment: same variables as the full page.
    public function testASingleBlockRenderPassesTheSameVariables(): void
    {
        $html = $this->renderProbe(new RenderContext(RenderMode::PREVIEW, 'de'), single: true);

        $this->assertStringContainsString('<p class="probe">77|probe|preview|de|preview</p>', $html);
    }

    private function renderProbe(RenderContext $context, ?RequestStack $stack = null, bool $single = false): string
    {
        $area = $this->makeArea();
        $section = $this->makeSection($area, layout: Section::LAYOUT_FULL, position: 0, previewPosition: 0);
        $column = $this->makeColumn($section, position: 0, previewPosition: 0);
        $block = $this->makeBlock($column, type: 'probe', publishedData: ['x' => 1], position: 0, previewPosition: 0, id: 77);

        $registry = new BlockTypeRegistry();
        $registry->register(new class () extends AbstractBlockType {
            public function getType(): string
            {
                return 'probe';
            }
            public function getLabel(): string
            {
                return 'Probe';
            }
            public function buildForm(FormBuilderInterface $builder, array $data): void
            {
            }
            public function getDefaultData(): array
            {
                return [];
            }
            public function getViewTemplate(): ?string
            {
                return '@TestRender/probe.html.twig';
            }
        });

        $renderer = new BlockRenderer(
            $this->makeTwig(extraTemplates: ['probe.html.twig' => self::VIEW_PROBE]),
            $stack ?? new RequestStack(),
            new AllowAllAccessChecker(),
            $registry,
            new \ContentBlocks\Section\SectionDecoratorCollection([]),
            new \ContentBlocks\Section\SectionSettingsDefaults([]),
            new \ContentBlocks\Section\SectionStyleRegistry([]),
            $this->makeTranslator(),
            new \ContentBlocks\Block\BlockDecoratorCollection([]),
            new \ContentBlocks\Block\BlockDataDefaults(),
            new BlockDataResolverCollection([new CoreBlockDataResolver()]),
        );

        return $single ? $renderer->renderBlock($block, $context) : $renderer->render($area, $context);
    }

    /**
     * renderBlock() produces a standalone fragment: just the block's own
     * wrapper (with its data-cb-block-id marker and rendered view), without
     * the surrounding section/column chrome or the preview overlay script.
     * This is what the builder hot-swaps into the iframe.
     */
    public function testRenderBlockProducesStandaloneFragment(): void
    {
        $area = $this->makeArea();
        $section = $this->makeSection($area, layout: Section::LAYOUT_FULL, position: 0, previewPosition: 0);
        $column = $this->makeColumn($section, position: 0, previewPosition: 0);
        $block = $this->makeBlock($column, type: 'text', publishedData: ['title' => 'Old'], draftData: ['title' => 'Fresh'], position: 0, previewPosition: 0, id: 4242);

        $renderer = $this->makeRenderer(mode: RenderMode::PREVIEW);
        $html = $renderer->renderBlock($block, new RenderContext(RenderMode::PREVIEW));

        // Draft data wins in preview, and the block keeps its marker so the
        // overlay can pin focus on the swapped element.
        $this->assertStringContainsString('Fresh', $html);
        $this->assertStringNotContainsString('Old', $html);
        $this->assertStringContainsString('data-cb-block-id="4242"', $html);
        $this->assertStringContainsString('data-cb-block-type="text"', $html);

        // Fragment only — no section/column wrappers or overlay bootstrap.
        $this->assertStringNotContainsString('data-cb-section-id', $html);
        $this->assertStringNotContainsString('content_blocks_asset_preview_overlay', $html);
    }

    /**
     * In public mode renderBlock() omits the preview-only markers.
     */
    public function testRenderBlockPublicModeOmitsPreviewMarkers(): void
    {
        $area = $this->makeArea();
        $section = $this->makeSection($area, layout: Section::LAYOUT_FULL, position: 0, previewPosition: 0);
        $column = $this->makeColumn($section, position: 0, previewPosition: 0);
        $block = $this->makeBlock($column, type: 'text', publishedData: ['title' => 'Pub'], position: 0, previewPosition: 0, id: 7);

        $renderer = $this->makeRenderer(mode: RenderMode::PUBLIC);
        $html = $renderer->renderBlock($block, new RenderContext(RenderMode::PUBLIC));

        $this->assertStringContainsString('Pub', $html);
        $this->assertStringNotContainsString('data-cb-block-id', $html);
    }

    // -------- Block data resolution seam --------

    /**
     * The point of the seam, end to end: a resolver registered after the core
     * one rewrites a field, and the rendered HTML shows the rewritten value.
     * This is what a translation package will do with $context->locale — proven
     * here without any such package existing.
     */
    public function testAHostResolverCanRewriteWhatABlockRenders(): void
    {
        $area = $this->makeArea();
        $column = $this->makeColumn(
            $this->makeSection($area, layout: Section::LAYOUT_FULL, position: 0, previewPosition: 0),
            position: 0,
            previewPosition: 0,
        );
        $this->makeBlock($column, type: 'text', publishedData: ['title' => 'Hello']);

        $localeAware = new class () implements BlockDataResolverInterface {
            public function resolve(Block $block, RenderContext $context, array $data): array
            {
                if ($context->locale === 'fr') {
                    $data['title'] = 'Bonjour';
                }

                return $data;
            }
        };

        $renderer = $this->makeRenderer(extraResolvers: [$localeAware]);

        $this->assertStringContainsString(
            'Bonjour',
            $renderer->render($area, new RenderContext(RenderMode::PUBLIC, 'fr')),
        );
        $this->assertStringContainsString(
            'Hello',
            $renderer->render($area, new RenderContext(RenderMode::PUBLIC)),
        );
    }

    /**
     * The chain threads one payload: each resolver sees what the previous
     * produced, so the core seeding step is genuinely first and the rest
     * refine rather than compete.
     */
    public function testResolversRunInOrderEachSeeingThePreviousPayload(): void
    {
        $area = $this->makeArea();
        $column = $this->makeColumn(
            $this->makeSection($area, layout: Section::LAYOUT_FULL, position: 0, previewPosition: 0),
            position: 0,
            previewPosition: 0,
        );
        $this->makeBlock($column, type: 'text', publishedData: ['title' => 'a']);

        $append = fn (string $suffix) => new class ($suffix) implements BlockDataResolverInterface {
            public function __construct(private readonly string $suffix)
            {
            }

            public function resolve(Block $block, RenderContext $context, array $data): array
            {
                $data['title'] = ($data['title'] ?? '') . $this->suffix;

                return $data;
            }
        };

        $html = $this->makeRenderer(extraResolvers: [$append('b'), $append('c')])
            ->render($area, new RenderContext(RenderMode::PUBLIC));

        $this->assertStringContainsString('abc', $html);
    }

    /**
     * The mode is pinned before the pipeline runs, so a resolver can branch on
     * PREVIEW vs PUBLIC without ever handling a null.
     */
    public function testResolversAlwaysSeeAResolvedMode(): void
    {
        $area = $this->makeArea();
        $column = $this->makeColumn(
            $this->makeSection($area, layout: Section::LAYOUT_FULL, position: 0, previewPosition: 0),
            position: 0,
            previewPosition: 0,
        );
        $this->makeBlock($column, type: 'text', publishedData: ['title' => 'Pub']);

        $spy = new class () implements BlockDataResolverInterface {
            /** @var list<?RenderMode> */
            public array $seen = [];

            public function resolve(Block $block, RenderContext $context, array $data): array
            {
                $this->seen[] = $context->mode;

                return $data;
            }
        };

        // No context at all — the renderer falls back to the request heuristic.
        $this->makeRenderer(extraResolvers: [$spy])->render($area);

        $this->assertSame([RenderMode::PUBLIC], $spy->seen);
    }

    // -------- Test factories below --------

    /**
     * @param list<BlockDataResolverInterface> $extraResolvers
     *        appended after CoreBlockDataResolver, as a host's would be
     */
    public function testThePickerGroupsTilesInCategoryOrder(): void
    {
        $registry = new BlockTypeRegistry();
        $registry->register($this->namedBlockType('gallery', 'Gallery'), 'media');
        $registry->register($this->namedBlockType('custom', 'Custom'));
        $registry->register($this->namedBlockType('title', 'Title'), 'text');
        $registry->register($this->namedBlockType('image', 'Image'), 'media');

        $html = $this->makeRenderer(mode: RenderMode::PREVIEW, registry: $registry)
            ->render($this->makeArea(), new RenderContext(RenderMode::PREVIEW));

        $tiles = $this->jsonBlock($html, 'cb-block-types');
        $this->assertSame(['title', 'gallery', 'image', 'custom'], array_column($tiles, 'type'));
        $this->assertSame(['text', 'media', 'media', 'other'], array_column($tiles, 'category'));
        // Only the groups that hold a tile, labels through the translator.
        $this->assertSame([
            ['name' => 'text', 'label' => 'cb.picker.category.text'],
            ['name' => 'media', 'label' => 'cb.picker.category.media'],
            ['name' => 'other', 'label' => 'cb.picker.category.other'],
        ], $this->jsonBlock($html, 'cb-block-categories'));
    }

    public function testTheHostsAssignmentAndOrderWin(): void
    {
        $registry = new BlockTypeRegistry();
        $registry->register($this->namedBlockType('title', 'Title'), 'text');
        $registry->register($this->namedBlockType('embed', 'Embed'), 'media');
        $categories = new BlockCategoryRegistry(
            BlockCategoryRegistry::resolve(['shop' => 'Shop']),
            ['embed' => 'shop'],
        );

        $html = $this->makeRenderer(mode: RenderMode::PREVIEW, registry: $registry, categories: $categories)
            ->render($this->makeArea(), new RenderContext(RenderMode::PREVIEW));

        $tiles = $this->jsonBlock($html, 'cb-block-types');
        $this->assertSame(['embed', 'title'], array_column($tiles, 'type'));
        $this->assertSame(['Shop', 'cb.picker.category.text'], array_column($this->jsonBlock($html, 'cb-block-categories'), 'label'));
    }

    public function testANearMissAssignmentStopsThePicker(): void
    {
        $registry = new BlockTypeRegistry();
        $registry->register($this->namedBlockType('gallery', 'Gallery'), 'media');

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('did you mean "gallery"');

        $this->makeRenderer(
            mode: RenderMode::PREVIEW,
            registry: $registry,
            categories: new BlockCategoryRegistry(null, ['gallry' => 'text']),
        )->render($this->makeArea(), new RenderContext(RenderMode::PREVIEW));
    }

    public function testThePublicPageCarriesNoPicker(): void
    {
        $html = $this->makeRenderer()->render($this->makeArea(), new RenderContext(RenderMode::PUBLIC));

        $this->assertStringNotContainsString('cb-block-categories', $html);
    }

    /** @return list<array<string, mixed>> */
    private function jsonBlock(string $html, string $id): array
    {
        $this->assertSame(1, preg_match('#<script type="application/json" id="' . $id . '">(.*?)</script>#s', $html, $m));
        $decoded = json_decode($m[1], true, flags: \JSON_THROW_ON_ERROR);
        $this->assertIsArray($decoded);

        return $decoded;
    }

    private function namedBlockType(string $type, string $label): AbstractBlockType
    {
        return new class ($type, $label) extends AbstractBlockType {
            public function __construct(private readonly string $type, private readonly string $label)
            {
            }
            public function getType(): string
            {
                return $this->type;
            }
            public function getLabel(): string
            {
                return $this->label;
            }
            public function buildForm(FormBuilderInterface $builder, array $data): void
            {
            }
            public function getDefaultData(): array
            {
                return [];
            }
        };
    }

    private function makeRenderer(
        RenderMode $mode = RenderMode::PUBLIC,
        array $extraResolvers = [],
        array $query = [],
        ?\ContentBlocks\Rendering\ColumnSettingsResolverCollection $columnResolvers = null,
        ?BuilderStructure $structure = null,
        ?BlockTypeRegistry $registry = null,
        ?BlockCategoryRegistry $categories = null,
        bool $builtInDecorator = false,
        ?string $gutter = null,
        ?\ContentBlocks\Rendering\SectionSettingsResolverCollection $sectionResolvers = null,
        int $defaultMaxWidth = 1320,
    ): BlockRenderer {
        $request = new Request(($mode === RenderMode::PREVIEW ? ['cb_preview' => '1'] : []) + $query);
        $stack = new RequestStack();
        $stack->push($request);

        if ($registry === null) {
            $registry = new BlockTypeRegistry();
            $registry->register($this->textBlockType());
        }

        return new BlockRenderer(
            $this->makeTwig(['text_view.html.twig' => '{{ data.title|default("") }}']),
            $stack,
            new AllowAllAccessChecker(),
            $registry,
            new \ContentBlocks\Section\SectionDecoratorCollection($builtInDecorator
                ? [new \ContentBlocks\Section\BuiltInSectionDecorator(new \ContentBlocks\Section\SectionStyleRegistry([]))]
                : []),
            new \ContentBlocks\Section\SectionSettingsDefaults([]),
            new \ContentBlocks\Section\SectionStyleRegistry([]),
            $this->makeTranslator(),
            new \ContentBlocks\Block\BlockDecoratorCollection([]),
            new \ContentBlocks\Block\BlockDataDefaults(),
            new BlockDataResolverCollection([new CoreBlockDataResolver(), ...$extraResolvers]),
            $columnResolvers ?? new \ContentBlocks\Rendering\ColumnSettingsResolverCollection(),
            new FixedBuilderStructureResolver($structure ?? new BuilderStructure()),
            categories: $categories ?? new BlockCategoryRegistry(),
            sectionGutter: $gutter,
            sectionSettingsResolvers: $sectionResolvers ?? new \ContentBlocks\Rendering\SectionSettingsResolverCollection(),
            defaultMaxWidth: $defaultMaxWidth,
        );
    }

    /**
     * Generic "text" block type used by most rendering tests; renders {{
     * data.title }}.
     */
    private function textBlockType(): AbstractBlockType
    {
        return new class () extends AbstractBlockType {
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
                return ['title' => ''];
            }
            public function getViewTemplate(): ?string
            {
                return '@TestRender/text_view.html.twig';
            }
        };
    }

    private function makeRendererWith(RequestStack $stack, AccessCheckerInterface $checker): BlockRenderer
    {
        return new BlockRenderer(
            $this->makeTwig(),
            $stack,
            $checker,
            new BlockTypeRegistry(),
            new \ContentBlocks\Section\SectionDecoratorCollection([]),
            new \ContentBlocks\Section\SectionSettingsDefaults([]),
            new \ContentBlocks\Section\SectionStyleRegistry([]),
            $this->makeTranslator(),
            new \ContentBlocks\Block\BlockDecoratorCollection([]),
            new \ContentBlocks\Block\BlockDataDefaults(),
            new BlockDataResolverCollection([new CoreBlockDataResolver()]),
        );
    }

    private function makeTranslator(): TranslatorInterface
    {
        return new class () implements TranslatorInterface {
            use TranslatorTrait;
        };
    }

    private function makeUrlGenerator(): UrlGeneratorInterface
    {
        return new class () implements UrlGeneratorInterface {
            private RequestContext $context;
            public function __construct()
            {
                $this->context = new RequestContext();
            }
            public function setContext(RequestContext $context): void
            {
                $this->context = $context;
            }
            public function getContext(): RequestContext
            {
                return $this->context;
            }
            public function generate(string $name, array $parameters = [], int $referenceType = self::ABSOLUTE_PATH): string
            {
                // Stable, deterministic URL for assertions; mirrors the real
                // route shape.
                return '/_route/' . $name;
            }
        };
    }

    /**
     * Real Twig environment with the package's templates, optionally augmented
     * with extra templates written to a temp dir under namespace `@TestRender`.
     *
     * @param array<string, string> $extraTemplates filename => content
     */
    private function makeTwig(array $extraTemplates = []): Environment
    {
        $loader = new FilesystemLoader();
        $loader->addPath(__DIR__ . '/../../templates', 'ContentBlocks');

        if (!empty($extraTemplates)) {
            $tmpDir = sys_get_temp_dir() . '/cb-test-' . uniqid('', true);
            mkdir($tmpDir, 0o777, true);
            foreach ($extraTemplates as $name => $content) {
                file_put_contents($tmpDir . '/' . $name, $content);
            }
            $loader->addPath($tmpDir, 'TestRender');
        }

        $env = new Environment($loader, ['strict_variables' => true]);
        $env->addExtension(new TranslationExtension($this->makeTranslator()));
        $env->addExtension(new SectionLayoutExtension(new SectionLayoutRegistry()));
        $env->addExtension(new RoutingExtension($this->makeUrlGenerator()));
        $env->addExtension(new \ContentBlocks\Twig\RoutingExtension($this->makeUrlGenerator()));
        $env->addExtension(new \ContentBlocks\Twig\ImageExtension(new \ContentBlocks\Image\PassthroughImageUrlResolver()));

        return $env;
    }

    private function makeArea(int $id = 1): ContentArea
    {
        $area = new ContentArea();
        $this->setId($area, $id);
        return $area;
    }

    private function makeSection(ContentArea $area, string $layout, int $position, int $previewPosition, ?int $id = null, bool $published = true): Section
    {
        static $auto = 100;
        $section = new Section();
        $section->setLayout($layout);
        $section->setPosition($position);
        $section->setPreviewPosition($previewPosition);
        $area->addSection($section);
        $this->setId($section, $id ?? $auto++);
        if ($published) {
            $this->markPublished($section);
        }
        return $section;
    }

    private function makeColumn(Section $section, int $position, int $previewPosition, ?int $id = null, bool $published = true): Column
    {
        static $auto = 200;
        $column = new Column();
        $column->setPosition($position);
        $column->setPreviewPosition($previewPosition);
        $section->addColumn($column);
        $this->setId($column, $id ?? $auto++);
        if ($published) {
            $this->markPublished($column);
        }
        return $column;
    }

    /** Stamps publishedAt, the way Section/Column::publish() does. */
    private function markPublished(Section|Column $entity): void
    {
        (new \ReflectionProperty($entity::class, 'publishedAt'))
            ->setValue($entity, new \DateTimeImmutable('2026-01-01 00:00:00'));
    }

    /**
     * @param array<string, mixed>|null $publishedData
     * @param array<string, mixed>|null $draftData
     */
    private function makeBlock(
        Column $column,
        string $type,
        ?array $publishedData,
        ?array $draftData = null,
        int $position = 0,
        int $previewPosition = 0,
        ?int $id = null,
    ): Block {
        static $auto = 1000;
        $block = new Block();
        $block->setType($type);
        $block->setPublishedData($publishedData);
        $block->setDraftData($draftData);
        $block->setPosition($position);
        $block->setPreviewPosition($previewPosition);
        $column->addBlock($block);
        $this->setId($block, $id ?? $auto++);
        return $block;
    }

    private function setId(object $entity, int $id): void
    {
        $ref = new \ReflectionProperty($entity::class, 'id');
        $ref->setValue($entity, $id);
    }
}
