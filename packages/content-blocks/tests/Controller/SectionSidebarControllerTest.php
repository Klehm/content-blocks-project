<?php

declare(strict_types=1);

namespace ContentBlocks\Tests\Controller;

use ContentBlocks\Builder\BuilderStructure;
use ContentBlocks\Controller\SectionSidebarController;
use ContentBlocks\Entity\Section;
use ContentBlocks\Event\AfterSectionSaveEvent;
use ContentBlocks\Event\BeforeSectionSaveEvent;
use ContentBlocks\Form\Type\PaletteColorType;
use ContentBlocks\Form\Type\SectionSettingsType;
use ContentBlocks\Palette\ColorPaletteRegistry;
use ContentBlocks\Rendering\BlockRendererInterface;
use ContentBlocks\Section\SectionSettingsDefaults;
use ContentBlocks\Section\SectionStyle;
use ContentBlocks\Section\SectionStyleProviderInterface;
use ContentBlocks\Section\SectionStyleRegistry;
use ContentBlocks\Tests\Fixtures\FixedBuilderStructureResolver;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\Form\Extension\HttpFoundation\HttpFoundationExtension;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\Forms;
use Symfony\Component\Form\FormTypeExtensionInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Generator\UrlGenerator;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;
use Twig\Environment;

final class SectionSidebarControllerTest extends ControllerTestCase
{
    /** Context captured from the mocked twig render() on GET. */
    private ?array $renderContext = null;

    public function testPostWithStylingCustomOffDropsTheStylingSubtree(): void
    {
        $section = $this->makeSettingsSection(id: 5);
        $controller = $this->makeController([$section]);

        // Switch off: browsers omit unchecked checkboxes from the payload.
        $response = $controller->settings(5, $this->makeFormRequest([
            'widthMode' => 'full',
            'styling' => ['backgroundColor' => ['palette' => 'custom', 'custom' => '#123456']],
        ]));

        $this->assertSame(204, $response->getStatusCode());
        $this->assertSame(1, $this->flushCount);

        $saved = $section->getDraftSettings();
        $this->assertArrayNotHasKey('styling', $saved, 'styling must be wiped while the switch is off');
        // The false flag prunes away — absence reads as "off" on the next GET.
        $this->assertArrayNotHasKey('stylingCustom', $saved);
    }

    // Blocks only: no section is ever selected, so its sidebar is refused.
    public function testHiddenSectionsHaveNoSidebar(): void
    {
        $controller = $this->makeController(
            [$this->makeSettingsSection(id: 5)],
            structure: new BuilderStructure(BuilderStructure::SECTIONS_HIDDEN),
        );

        $this->assertSame(409, $controller->settings(5, Request::create('/_content-blocks/section/5/settings'))->getStatusCode());
        $this->assertSame(409, $controller->settings(5, $this->makeFormRequest(['widthMode' => 'centered']))->getStatusCode());
        $this->assertSame(0, $this->flushCount);
    }

    // `content_blocks.structure.columns: false`
    public function testLockedColumnsLeaveTheLayoutOut(): void
    {
        $controller = $this->makeController(
            [$this->makeSettingsSection(id: 5)],
            structure: new BuilderStructure(columns: false),
        );
        $controller->settings(5, Request::create('/_content-blocks/section/5/settings'));
        $view = $this->renderedFormView();

        foreach (['display', 'displayTablet', 'displayMobile', 'sliderLoop', 'accordionSingle'] as $name) {
            $this->assertArrayNotHasKey($name, $view->children, $name);
        }
        $this->assertArrayHasKey('widthMode', $view->children);
        $this->assertFalse($this->renderContext['editableColumns']);
    }

    public function testLockedColumnsKeepTheStoredDisplayOnSave(): void
    {
        $section = $this->makeSettingsSection(id: 5, settings: ['display' => 'tabs']);

        $this->makeController([$section], structure: new BuilderStructure(columns: false))
            ->settings(5, $this->makeFormRequest(['widthMode' => 'centered', 'display' => 'grid']));

        $this->assertSame('tabs', $section->getDraftSettings()['display']);
        $this->assertSame('centered', $section->getDraftSettings()['widthMode']);
    }

    // `content_blocks.styling.section: false`: presets only.
    public function testWithStylingOffOnlyThePresetIsOffered(): void
    {
        $this->makeController([$this->makeSettingsSection(id: 5)], sectionStyling: false)
            ->settings(5, Request::create('/_content-blocks/section/5/settings'));
        $view = $this->renderedFormView();

        $this->assertArrayNotHasKey('styling', $view->children);
        $this->assertArrayNotHasKey('stylingCustom', $view->children);
        $this->assertArrayHasKey('styleName', $view->children);
    }

    // Hiding the fields must not wipe what an editor set before.
    public function testWithStylingOffTheStoredStylingSurvivesASave(): void
    {
        $section = $this->makeSettingsSection(id: 5, settings: [
            'stylingCustom' => true,
            'styling' => ['backgroundColor' => '#abcdef'],
        ]);

        $response = $this->makeController([$section], sectionStyling: false)
            ->settings(5, $this->makeFormRequest([
                'widthMode' => 'centered',
                'styling' => ['backgroundColor' => ['palette' => 'custom', 'custom' => '#000000']],
            ]));

        $this->assertSame(204, $response->getStatusCode());
        $saved = $section->getDraftSettings();
        $this->assertSame('centered', $saved['widthMode']);
        $this->assertTrue($saved['stylingCustom']);
        $this->assertSame('#abcdef', $saved['styling']['backgroundColor'], 'a posted value is ignored');
    }

    /** The range posts a string; the veil is stored as an int, 0 not at all. */
    public function testABackgroundImageAndItsVeilAreSaved(): void
    {
        $section = $this->makeSettingsSection(id: 5);
        $this->makeController([$section])->settings(5, $this->makeFormRequest([
            'widthMode' => 'full',
            'stylingCustom' => '1',
            'styling' => [
                'backgroundImage' => '/uploads/hero.jpg',
                'backgroundSize' => '',
                'backgroundPosition' => 'bottom',
                'overlayOpacity' => '45',
            ],
        ]));

        $styling = $section->getDraftSettings()['styling'] ?? [];
        $this->assertSame('/uploads/hero.jpg', $styling['backgroundImage']);
        $this->assertSame('bottom', $styling['backgroundPosition']);
        $this->assertSame(45, $styling['overlayOpacity']);
        $this->assertArrayNotHasKey('backgroundSize', $styling);

        $this->makeController([$section])->settings(5, $this->makeFormRequest([
            'widthMode' => 'full',
            'stylingCustom' => '1',
            'styling' => ['backgroundImage' => '/uploads/hero.jpg', 'overlayOpacity' => '0'],
        ]));
        $this->assertArrayNotHasKey('overlayOpacity', $section->getDraftSettings()['styling'] ?? []);
    }

    public function testPostWithStylingCustomOnKeepsTheStylingSubtree(): void
    {
        $section = $this->makeSettingsSection(id: 5);
        $controller = $this->makeController([$section]);

        $response = $controller->settings(5, $this->makeFormRequest([
            'widthMode' => 'full',
            'stylingCustom' => '1',
            'styling' => ['backgroundColor' => ['palette' => 'custom', 'custom' => '#123456']],
        ]));

        $this->assertSame(204, $response->getStatusCode());

        $saved = $section->getDraftSettings();
        $this->assertTrue($saved['stylingCustom']);
        $this->assertSame('#123456', $saved['styling']['backgroundColor']);
    }

    public function testASaveIsBracketedByItsTwoEventsWithTheSettingsToWrite(): void
    {
        $section = $this->makeSettingsSection(id: 5, settings: []);
        $events = new EventDispatcher();
        $seen = [];
        $events->addListener(BeforeSectionSaveEvent::class, function (BeforeSectionSaveEvent $e) use (&$seen, $section): void {
            $seen[] = ['before', $e->section === $section, $e->settings['styleName'] ?? null, $section->getDraftSettings()['styleName'] ?? null];
        });
        $events->addListener(AfterSectionSaveEvent::class, function (AfterSectionSaveEvent $e) use (&$seen): void {
            $seen[] = ['after', $e->area->getId(), $e->section->getDraftSettings()['styleName'] ?? null];
        });

        $response = $this->makeController([$section], events: $events)
            ->settings(5, $this->makeFormRequest(['widthMode' => 'full', 'styleName' => 'airy']));

        $this->assertSame(204, $response->getStatusCode());
        $this->assertSame([['before', true, 'airy', null], ['after', 1, 'airy']], $seen);
    }

    public function testARefusedSaveAnswers409AndKeepsTheDraft(): void
    {
        $section = $this->makeSettingsSection(id: 5, settings: ['styleName' => 'airy']);
        $events = new EventDispatcher();
        $events->addListener(
            BeforeSectionSaveEvent::class,
            fn (BeforeSectionSaveEvent $e) => $e->refuse('Pick a brand style.'),
        );
        $after = 0;
        $events->addListener(AfterSectionSaveEvent::class, function () use (&$after): void {
            ++$after;
        });

        $response = $this->makeController([$section], events: $events)
            ->settings(5, $this->makeFormRequest(['widthMode' => 'full', 'styleName' => '']));

        $this->assertSame(409, $response->getStatusCode());
        $this->assertSame('Pick a brand style.', json_decode((string) $response->getContent(), true)['message']);
        $this->assertSame('airy', $section->getDraftSettings()['styleName']);
        $this->assertSame(0, $after);
    }

    public function testUntouchedStylingFieldsAreNotPersisted(): void
    {
        // Flipping the switch on autosaves immediately, with every styling
        // field still empty. Those nulls must be pruned — persisting them
        // would mask the preset's values on the next sidebar prefill.
        $section = $this->makeSettingsSection(id: 5, settings: ['styleName' => 'airy']);
        $controller = $this->makeController([$section]);

        $response = $controller->settings(5, $this->makeFormRequest([
            'widthMode' => 'full',
            'styleName' => 'airy',
            'stylingCustom' => '1',
            'styling' => [
                'backgroundColor' => ['palette' => '', 'custom' => ''],
                'padding' => ['desktop' => ['top' => '', 'right' => '', 'bottom' => '', 'left' => '']],
            ],
        ]));

        $this->assertSame(204, $response->getStatusCode());

        $saved = $section->getDraftSettings();
        $this->assertTrue($saved['stylingCustom']);
        $this->assertArrayNotHasKey('styling', $saved);
        $this->assertSame('airy', $saved['styleName']);
    }

    public function testGetPrefillsStylingFieldsFromTheSelectedPreset(): void
    {
        $section = $this->makeSettingsSection(id: 5, settings: ['styleName' => 'airy']);
        $controller = $this->makeController([$section]);

        $response = $controller->settings(5, Request::create('/_content-blocks/section/5/settings'));

        $this->assertSame(200, $response->getStatusCode());
        $view = $this->renderedFormView();

        // Preset settings surface as the styling fields' starting values…
        $this->assertSame('80', $view['styling']['padding']['desktop']['top']->vars['value']);
        // …but a fresh section starts with the switch off.
        $this->assertFalse($view['stylingCustom']->vars['checked']);
    }

    public function testGetTreatsLegacyStylingValuesAsCustomized(): void
    {
        $section = $this->makeSettingsSection(id: 5, settings: [
            'styling' => ['backgroundColor' => '#abcdef'],
        ]);
        $controller = $this->makeController([$section]);

        $controller->settings(5, Request::create('/_content-blocks/section/5/settings'));

        // Pre-switch sections carry styling but no flag: shown as customized
        // so their values stay visible and survive the next save.
        $this->assertTrue($this->renderedFormView()['stylingCustom']->vars['checked']);
    }

    public function testTheFormPostsWhereverTheHostMountedTheRoute(): void
    {
        $section = $this->makeSettingsSection(id: 5);
        $controller = $this->makeController([$section]);

        $controller->settings(5, Request::create('/admin/cb/section/5/settings'));

        $this->assertSame('/admin/cb/section/5/settings', $this->renderedFormView()->vars['action']);
    }

    public function testGetListsTheLiveColumnsInDraftOrderWithTheirNames(): void
    {
        $section = $this->makeSettingsSection(id: 5);
        $second = $this->makeColumn($section, 51, 1);
        $second->setDraftSettings(['label' => 'Specs']);
        $this->makeColumn($section, 50, 0);
        $this->makeColumn($section, 52, 2)->setDeleted(true);
        $controller = $this->makeController([$section]);

        $controller->settings(5, Request::create('/_content-blocks/section/5/settings'));

        $this->assertSame(
            [['id' => 50, 'label' => null], ['id' => 51, 'label' => 'Specs']],
            $this->renderContext['columns'],
        );
        $this->assertSame(2, $this->renderContext['columnCount']);
        $this->assertSame(20, $this->renderContext['maxColumns']);
    }

    public function testTheColumnsStyleTabHasOnePanelPerLiveColumnPrefilled(): void
    {
        $section = $this->makeSettingsSection(id: 5);
        $this->makeColumn($section, 50, 0)->setDraftSettings([
            'label' => 'Intro',
            'styling' => ['backgroundColor' => '#1e293b'],
        ]);
        $this->makeColumn($section, 51, 1);
        $this->makeColumn($section, 52, 2)->setDeleted(true);

        $this->makeController([$section])->settings(5, Request::create('/_content-blocks/section/5/settings'));
        $view = $this->renderedFormView();

        $styles = $view->children[SectionSettingsType::COLUMN_STYLES];
        $this->assertSame(['c50', 'c51'], array_keys($styles->children));
        $this->assertSame(SectionSettingsType::TAB_COLUMN_STYLES, $styles->vars['cb_group']);
        $this->assertSame(
            ['c50' => ['label' => 'Intro', 'n' => 1], 'c51' => ['label' => null, 'n' => 2]],
            $styles->vars['cb_column_titles'],
        );
        $this->assertSame('#1e293b', $styles->children['c50']->vars['value']['backgroundColor']);
        // No margin: it would fight the row's gap and the spans.
        $this->assertArrayNotHasKey('margin', $styles->children['c50']->children);
        $this->assertArrayHasKey('borderRadius', $styles->children['c50']->children);
    }

    public function testAColumnsStyleIsWrittenToThatColumnOnly(): void
    {
        $section = $this->makeSettingsSection(id: 5);
        $first = $this->makeColumn($section, 50, 0);
        $first->setPublishedSettings(['label' => 'Intro']);
        $second = $this->makeColumn($section, 51, 1);

        $response = $this->makeController([$section])->settings(5, $this->makeFormRequest([
            'widthMode' => 'full',
            SectionSettingsType::COLUMN_STYLES => [
                'c50' => [
                    'backgroundColor' => ['palette' => 'custom', 'custom' => '#123456'],
                    'borderRadius' => [
                        'desktop' => ['top' => '12', 'right' => '4', 'bottom' => '', 'left' => ''],
                        'mobile' => ['top' => '0'],
                    ],
                    'padding' => ['desktop' => ['top' => '24', 'right' => '', 'bottom' => '', 'left' => '']],
                ],
                'c51' => [],
            ],
        ]));

        $this->assertSame(204, $response->getStatusCode());
        $this->assertSame([
            'label' => 'Intro',
            'styling' => [
                'padding' => ['desktop' => ['top' => 24]],
                'backgroundColor' => '#123456',
                'borderRadius' => ['desktop' => ['top' => 12, 'right' => 4], 'mobile' => ['top' => 0]],
            ],
        ], $first->getDraftSettings());
        $this->assertNull($second->getDraftSettings(), 'an unchanged column stays published');
        $this->assertArrayNotHasKey(SectionSettingsType::COLUMN_STYLES, $section->getDraftSettings());
    }

    public function testClearingAColumnsStyleKeepsItsLabel(): void
    {
        $section = $this->makeSettingsSection(id: 5);
        $column = $this->makeColumn($section, 50, 0);
        $column->setDraftSettings(['label' => 'Intro', 'styling' => ['borderRadius' => 8]]);

        $this->makeController([$section])->settings(5, $this->makeFormRequest([
            'widthMode' => 'full',
            SectionSettingsType::COLUMN_STYLES => ['c50' => ['borderRadius' => ['desktop' => ['top' => '', 'right' => '', 'bottom' => '', 'left' => '']]]],
        ]));

        $this->assertSame(['label' => 'Intro'], $column->getDraftSettings());
    }

    /** Section styling off, or columns locked: no tab, stored values kept. */
    public function testTheColumnsStyleTabFollowsStylingAndColumnLocks(): void
    {
        $section = $this->makeSettingsSection(id: 5);
        $column = $this->makeColumn($section, 50, 0);
        $column->setDraftSettings(['styling' => ['borderRadius' => 8]]);

        $this->makeController([$section], sectionStyling: false)
            ->settings(5, Request::create('/_content-blocks/section/5/settings'));
        $this->assertArrayNotHasKey(SectionSettingsType::COLUMN_STYLES, $this->renderedFormView()->children);

        $this->makeController([$section], structure: new BuilderStructure(columns: false))
            ->settings(5, Request::create('/_content-blocks/section/5/settings'));
        $this->assertArrayNotHasKey(SectionSettingsType::COLUMN_STYLES, $this->renderedFormView()->children);

        $this->makeController([$section], sectionStyling: false)->settings(5, $this->makeFormRequest([
            'widthMode' => 'full',
            SectionSettingsType::COLUMN_STYLES => ['c50' => ['borderRadius' => ['desktop' => ['top' => '30']]]],
        ]));
        $this->assertSame(['styling' => ['borderRadius' => 8]], $column->getDraftSettings());
    }

    public function testTheDisplayFieldStartsFromTheStoredSetting(): void
    {
        $controller = $this->makeController([$this->makeSettingsSection(id: 5, settings: ['display' => 'tabs'])]);

        $controller->settings(5, Request::create('/_content-blocks/section/5/settings'));

        $this->assertSame('tabs', $this->renderedFormView()['display']->vars['value']);
    }

    public function testASavedDisplayLandsInTheDraftSettings(): void
    {
        $section = $this->makeSettingsSection(id: 5);
        $controller = $this->makeController([$section]);

        $response = $controller->settings(5, $this->makeFormRequest(['display' => 'tabs', 'widthMode' => 'full']));

        $this->assertSame(204, $response->getStatusCode());
        $this->assertSame('tabs', $section->getDraftSettings()['display'] ?? null);
    }

    public function testAnAnchorIsSavedCleaned(): void
    {
        $section = $this->makeSettingsSection(id: 5);
        $controller = $this->makeController([$section]);

        $response = $controller->settings(5, $this->makeFormRequest(['anchor' => ' #Our prices', 'widthMode' => 'full']));

        $this->assertSame(204, $response->getStatusCode());
        $this->assertSame('Our-prices', $section->getDraftSettings()['anchor'] ?? null);
    }

    public function testAnAnchorThatCannotBeAnIdIsRefusedWithItsReason(): void
    {
        $section = $this->makeSettingsSection(id: 5);
        $controller = $this->makeController([$section]);

        $response = $controller->settings(5, $this->makeFormRequest(['anchor' => '2-prix', 'widthMode' => 'full']));

        $this->assertSame(422, $response->getStatusCode());
        $errors = $this->renderedFormView()['anchor']->vars['errors'];
        $this->assertSame('cb.section.settings.anchor_invalid', $errors[0]->getMessageTemplate());
        $this->assertNull($section->getDraftSettings()['anchor'] ?? null);
    }

    /** An older host stored a plain number: it opens as the desktop value. */
    public function testColumnsPerRowReadsANumberAndSavesAMap(): void
    {
        $section = $this->makeSettingsSection(id: 5, settings: ['columnsPerRow' => 3]);
        $section->addColumn(new \ContentBlocks\Entity\Column());
        $section->addColumn(new \ContentBlocks\Entity\Column());
        $controller = $this->makeController([$section]);

        $controller->settings(5, Request::create('/_content-blocks/section/5/settings'));
        $this->assertSame('3', $this->renderedFormView()['columnsPerRow']['desktop']->vars['value']);

        $controller->settings(5, $this->makeFormRequest([
            'columnsPerRow' => ['desktop' => '4', 'tablet' => '', 'mobile' => '2'],
            'widthMode' => 'full',
        ]));
        $this->assertSame(['desktop' => 4, 'mobile' => 2], $section->getDraftSettings()['columnsPerRow'] ?? null);
    }

    /** Kept with the styling switch off, and absent once nothing is hidden. */
    public function testVisibilityIsSavedOutsideTheStyling(): void
    {
        $section = $this->makeSettingsSection(id: 5, settings: ['hiddenOn' => 'garbage']);
        $controller = $this->makeController([$section]);

        $controller->settings(5, $this->makeFormRequest(['hiddenOn' => ['mobile'], 'widthMode' => 'full']));
        $this->assertSame(['mobile'], $section->getDraftSettings()['hiddenOn'] ?? null);

        $controller->settings(5, $this->makeFormRequest(['widthMode' => 'full']));
        $this->assertArrayNotHasKey('hiddenOn', $section->getDraftSettings() ?? []);
    }

    /** One column has nothing to reverse. */
    public function testReverseOnMobileIsOfferedFromTwoColumns(): void
    {
        $single = $this->makeSettingsSection(id: 5);
        $single->addColumn(new \ContentBlocks\Entity\Column());
        $this->makeController([$single])->settings(5, Request::create('/_content-blocks/section/5/settings'));
        $this->assertArrayNotHasKey('reverseOnMobile', $this->renderedFormView()->children);

        $pair = $this->makeSettingsSection(id: 5);
        $pair->addColumn(new \ContentBlocks\Entity\Column());
        $pair->addColumn(new \ContentBlocks\Entity\Column());
        $controller = $this->makeController([$pair]);
        $controller->settings(5, Request::create('/_content-blocks/section/5/settings'));
        $this->assertArrayHasKey('reverseOnMobile', $this->renderedFormView()->children);

        $controller->settings(5, $this->makeFormRequest(['reverseOnMobile' => '1', 'widthMode' => 'full']));
        $this->assertTrue($pair->getDraftSettings()['reverseOnMobile'] ?? null);
    }

    public function testPerViewportDisplaysAreStoredOnlyWhereTheyDiffer(): void
    {
        $section = $this->makeSettingsSection(id: 5);
        $controller = $this->makeController([$section]);

        $response = $controller->settings(5, $this->makeFormRequest([
            'widthMode' => 'full',
            'display' => 'tabs',
            'displayTablet' => 'inherit',
            // Tabs never become a slider: clamped back to the tabs above.
            'displayMobile' => 'slider',
            'sliderPerView' => ['desktop' => '3', 'tablet' => '', 'mobile' => '1'],
            'sliderControls' => 'arrows',
            'sliderContinuous' => '1',
            'sliderSpeed' => '25',
            'sliderHoverSpeed' => '0',
            'sliderDirection' => 'backward',
            'sliderIndicator' => 'counter',
            'sliderStep' => 'page',
            'sliderDrag' => '1',
        ]));

        $this->assertSame(204, $response->getStatusCode());
        $saved = $section->getDraftSettings();
        $this->assertSame('tabs', $saved['display']);
        $this->assertArrayNotHasKey('displayTablet', $saved);
        $this->assertArrayNotHasKey('displayMobile', $saved);
        $this->assertSame(['desktop' => 3, 'mobile' => 1], $saved['sliderPerView']);
        $this->assertSame('arrows', $saved['sliderControls']);
        $this->assertTrue($saved['sliderContinuous']);
        $this->assertSame(25, $saved['sliderSpeed']);
        $this->assertSame(0, $saved['sliderHoverSpeed']);
        $this->assertSame('backward', $saved['sliderDirection']);
        $this->assertSame('counter', $saved['sliderIndicator']);
        $this->assertSame('page', $saved['sliderStep']);
        $this->assertTrue($saved['sliderDrag']);

        $controller->settings(5, $this->makeFormRequest([
            'widthMode' => 'full',
            'display' => 'grid',
            'displayTablet' => 'inherit',
            'displayMobile' => 'slider',
        ]));
        $this->assertSame('slider', $section->getDraftSettings()['displayMobile'] ?? null);
    }

    /** Ranks come from a preview drag, never from this form. */
    public function testSavingTheFormKeepsTheSectionRanks(): void
    {
        $section = $this->makeSettingsSection(id: 5, settings: ['_order' => ['mobile' => 2]]);

        $this->makeController([$section])->settings(5, $this->makeFormRequest([
            'widthMode' => 'full',
            'classes' => 'hero',
            '_order' => ['mobile' => 9],
        ]));

        $saved = $section->getDraftSettings();
        $this->assertSame('hero', $saved['classes']);
        $this->assertSame(['mobile' => 2], $saved['_order']);
    }

    /** A host field comes from a stock type extension, no fork needed. */
    public function testAFieldAddedByATypeExtensionIsRenderedAndSaved(): void
    {
        $section = $this->makeSettingsSection(id: 5, settings: ['anchorId' => 'intro']);
        $extension = new class () extends \Symfony\Component\Form\AbstractTypeExtension {
            public static function getExtendedTypes(): iterable
            {
                return [SectionSettingsType::class];
            }

            public function buildForm(\Symfony\Component\Form\FormBuilderInterface $builder, array $options): void
            {
                $builder->add('anchorId', \Symfony\Component\Form\Extension\Core\Type\TextType::class, [
                    'required' => false,
                ]);
            }
        };

        $this->makeController([$section], [$extension])
            ->settings(5, Request::create('/_content-blocks/section/5/settings'));
        $this->assertSame('intro', $this->renderedFormView()['anchorId']->vars['value']);

        $response = $this->makeController([$section], [$extension])
            ->settings(5, $this->makeFormRequest(['anchorId' => 'faq', 'widthMode' => 'full']));

        $this->assertSame(204, $response->getStatusCode());
        $this->assertSame('faq', $section->getDraftSettings()['anchorId'] ?? null);
    }

    public function testEachFieldKnowsItsTabPanelAndIcons(): void
    {
        $this->makeController([$this->makeSettingsSection(id: 5)])
            ->settings(5, Request::create('/_content-blocks/section/5/settings'));
        $view = $this->renderedFormView();

        $this->assertSame(SectionSettingsType::TAB_STRUCTURE, $view['widthMode']->vars['cb_group']);
        $this->assertSame(SectionSettingsType::PANEL_WIDTH, $view['widthMode']->vars['cb_panel']);
        $this->assertSame(SectionSettingsType::TAB_STRUCTURE, $view['sliderLoop']->vars['cb_group']);
        $this->assertSame(SectionSettingsType::PANEL_LAYOUT, $view['sliderLoop']->vars['cb_panel']);
        $this->assertSame(SectionSettingsType::PANEL_LAYOUT, $view['display']->vars['cb_panel']);
        $this->assertSame(SectionSettingsType::PANEL_LAYOUT, $view['sliderPeek']->vars['cb_panel']);
        $this->assertSame(SectionSettingsType::PANEL_ADVANCED, $view['anchor']->vars['cb_panel']);
        $this->assertSame(SectionSettingsType::TAB_STYLING, $view['styling']->vars['cb_group']);
        $this->assertSame('display-slider', $view['display']->vars['cb_icons']['slider']);
        $this->assertSame('auto', $view['displayTablet']->vars['cb_icons']['inherit']);
        $this->assertSame(
            'cb.section.settings.styling_custom_tooltip',
            $view['stylingCustom']->vars['cb_help_tooltip'],
        );
    }

    // -------- plumbing --------

    public function testASaveAnswersWithTheSavedSectionsPreviewMarkup(): void
    {
        $section = $this->makeSettingsSection(id: 5);
        $renderer = $this->createMock(BlockRendererInterface::class);
        $renderer->expects($this->once())->method('renderSection')
            ->willReturnCallback(function (Section $rendered) use ($section): string {
                $this->assertSame($section, $rendered);

                return '<section data-mode="' . $rendered->getDraftSettings()['widthMode'] . '"></section>';
            });
        $controller = $this->makeController([$section], renderer: $renderer);

        $response = $controller->settings(5, $this->makeFormRequest(['widthMode' => 'centered']));

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame(
            ['hotReload' => true, 'html' => '<section data-mode="centered"></section>'],
            json_decode((string) $response->getContent(), true),
        );
    }

    // The builder then fetches the markup from the render endpoint.
    public function testARenderThatThrowsStillSavesAndAnswers204(): void
    {
        $section = $this->makeSettingsSection(id: 5);
        $renderer = $this->createMock(BlockRendererInterface::class);
        $renderer->method('renderSection')->willThrowException(new \RuntimeException('broken view'));
        $controller = $this->makeController([$section], renderer: $renderer);

        $response = $controller->settings(5, $this->makeFormRequest(['widthMode' => 'centered']));

        $this->assertSame(204, $response->getStatusCode());
        $this->assertSame('centered', $section->getDraftSettings()['widthMode'] ?? null);
    }

    private function makeSettingsSection(int $id, array $settings = []): Section
    {
        $area = $this->makeArea(1);
        $section = $this->makeSection($area, $id);
        if ($settings !== []) {
            $section->setDraftSettings($settings);
        }

        return $section;
    }

    /**
     * @param list<object> $entities
     * @param list<FormTypeExtensionInterface> $typeExtensions
     */
    private function makeController(
        array $entities,
        array $typeExtensions = [],
        bool $sectionStyling = true,
        ?BuilderStructure $structure = null,
        ?EventDispatcher $events = null,
        ?BlockRendererInterface $renderer = null,
    ): SectionSidebarController {
        $styleRegistry = new SectionStyleRegistry([
            new class () implements SectionStyleProviderInterface {
                public function getStyles(): array
                {
                    return [new SectionStyle('airy', 'Airy', '', [
                        'styling' => ['padding' => ['desktop' => ['top' => 80, 'bottom' => 80]]],
                    ])];
                }
            },
        ]);

        $twig = $this->createMock(Environment::class);
        $twig->method('render')->willReturnCallback(function (string $tpl, array $context): string {
            $this->renderContext = $context;

            return '<form></form>';
        });

        $em = $this->makeEm($entities);

        return new SectionSidebarController(
            $em,
            $this->makeAccessChecker(),
            $this->makeFormFactory($styleRegistry, $typeExtensions),
            $twig,
            $this->makeCsrfManager(),
            new SectionSettingsDefaults([]),
            $styleRegistry,
            $this->makeJournal($em),
            $this->makeUrlGenerator(),
            $sectionStyling,
            new FixedBuilderStructureResolver($structure ?? new BuilderStructure()),
            $events,
            $renderer,
        );
    }

    /** A host that mounted the builder endpoints under `/admin/cb`. */
    private function makeUrlGenerator(): UrlGeneratorInterface
    {
        $routes = new RouteCollection();
        $routes->add('content_blocks_section_settings', new Route('/admin/cb/section/{id}/settings'));

        return new UrlGenerator($routes, new RequestContext());
    }

    /**
     * @param list<FormTypeExtensionInterface> $typeExtensions
     */
    private function makeFormFactory(SectionStyleRegistry $styleRegistry, array $typeExtensions = []): FormFactoryInterface
    {
        return Forms::createFormFactoryBuilder()
            ->addExtension(new HttpFoundationExtension())
            ->addTypeExtensions($typeExtensions)
            ->addType(new SectionSettingsType($styleRegistry))
            ->addType(new PaletteColorType(new ColorPaletteRegistry([])))
            ->getFormFactory();
    }

    private function makeFormRequest(array $payload): Request
    {
        return Request::create(
            '/_content-blocks/section/5/settings',
            'POST',
            ['section_settings' => $payload],
            server: ['HTTP_X-CSRF-Token' => 'token'],
        );
    }

    private function renderedFormView(): FormView
    {
        $this->assertNotNull($this->renderContext, 'GET should have rendered the sidebar template');
        $this->assertInstanceOf(FormView::class, $this->renderContext['form']);

        return $this->renderContext['form'];
    }
}
