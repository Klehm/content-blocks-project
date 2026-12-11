# Sections as tabs

Columns shown as tabs give each tab one column. When a tab needs its own
columns, background or spacing, make each tab a whole **section**: tick *Show
as a tab* in the section's **Tab** panel, or use *Turn into tabs* on the
section toolbar. Sections shown as tabs that follow each other form one group.

A section shown as a tab can show its own columns as tabs or an accordion on
desktop and tablet. On a phone the group itself turns into an accordion, so
such a section stacks its columns there instead, each under its title: the
mobile display offers only *Grid* and *Slider*. The titles are
`.cb-col-title` paragraphs, shown only then, for you to restyle.

## Tab styles

A group's look is a **tab style**, picked on its first tab and applied to the
whole group. Three ship with the package:

| Name | Look | Fields besides the title |
|---|---|---|
| `underline` | underlined tabs (default) | subtitle, icon |
| `pills` | rounded buttons | icon |
| `cards` | a grid of cards, icon on top | subtitle, icon |

A style is a `ContentBlocks\Section\TabStyle`:

- `name`: stored in the first tab's settings (`tabStyle`), and the class
  `cb-section-tabs--<name>` on the group
- `label`: a text or a translation key (`content_blocks` domain)
- `cssClass`: added to the group beside that class
- `fields`: the built-in fields the editor fills in, among `subtitle` and
  `icon`. The sidebar shows only those the group's style asks for
- `template`: a Twig template drawing one tab, in place of the core's

### From the config

```yaml
# config/packages/content_blocks.yaml
content_blocks:
    section:
        tab_styles:
            pills: false                 # hide a built-in style
            cards: { css_class: 'my-cards' }   # restyle one, the rest kept
            steps:                       # add one
                label: 'Numbered steps'
                css_class: 'my-steps'
                fields: []               # the title alone
                template: 'content_blocks/tab_steps.html.twig'
```

### From PHP

Implement `TabStyleProviderInterface` (autoconfigured). Providers are read
after the built-in styles and the config, so a provider re-using a name wins:

```php
use ContentBlocks\Section\TabStyle;
use ContentBlocks\Section\TabStyleProviderInterface;

final class BrandTabStyles implements TabStyleProviderInterface
{
    public function getTabStyles(): iterable
    {
        yield new TabStyle('brand', 'Brand', 'brand-tabs', [TabStyle::FIELD_ICON], 'tabs/brand.html.twig');
    }
}
```

The first style offered is the default. A group whose style was removed falls
back on it.

### The tab template

The template draws the inside of one tab: the `<label>` in the nav, and the
header shown above each panel on a phone. It receives:

- `tab`: `title`, `subtitle`, `icon` (a stored path, through `cb_image()`),
  and `settings`, the section's whole settings
- `section`: the section's view model
- `n`: the tab's number, from 1
- `style`: the `TabStyle`

The package's own is `@ContentBlocks/render/section_tab.html.twig`. Its icon
is decorative, beside the title, so it carries `alt=""` and
`aria-hidden="true"`; keep both in a template of your own, or the
[SEO audit](./seo.md) reports an image without a description.

### Fields of your own

Add a field to the **Tab** panel with a form type extension on
`SectionSettingsType`, and show it only for the styles that draw it with
`SectionSettingsType::tabStyleCondition()`. Its value lands in the section's
settings, and the style's template reads it from `tab.settings`:

```php
final class TabBadgeExtension extends AbstractTypeExtension
{
    public static function getExtendedTypes(): iterable
    {
        return [SectionSettingsType::class];
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('tabBadge', TextType::class, [
            'required' => false,
            'cb_panel' => SectionSettingsType::PANEL_TAB,
            'row_attr' => ['data-cb-condition' => SectionSettingsType::tabStyleCondition(['steps'])],
        ]);
    }
}
```

```twig
{# content_blocks/tab_steps.html.twig #}
<span class="my-steps__number">{{ n }}</span>
<span class="cb-section-tabs__title">{{ tab.title ?? 'Step ' ~ n }}</span>
{% if tab.settings.tabBadge ?? null %}<span class="my-steps__badge">{{ tab.settings.tabBadge }}</span>{% endif %}
```

The main sandbox runs this example: `App\ContentBlocks\Form\TabBadgeExtension`
and the `steps` style in its config.

In the builder, a tab drawn by your template is redrawn by reloading the
preview whenever one of its sections is saved, since the builder cannot know
which settings your template reads.

A copied tab (duplicated, pasted, or inserted from the library) joins the
group it lands next to.

## Width

The tab bar is as wide as the content of the **first** tab: when that section
is *Centered*, the group carries its max width as `--cb-tabs-max-w` and the
bar is centered and capped to it, edge to edge with the panels. A full-width
first tab (or a max width of 0) leaves the bar full width.

`--cb-tabs-max-w` is yours to set too, for groups without a width of their
own:

```css
:root {
    --cb-tabs-max-w: 1200px;
}
```

If your theme pads its sections, pad the bar the same way so their edges
still meet on a small screen:

```css
.cb-section-tabs__nav {
    box-sizing: content-box;
    padding-inline: 12px;
}
```

## Links to a tab

Give the section an anchor (*Advanced* panel): `#pricing` opens its tab. When
it shows its own columns as tabs or an accordion, `#pricing-2` opens its tab
and then its second column, as on any section.

## Translation

With [`klehm/content-blocks-i18n`](./translation.md), a tab's title and
subtitle are translated in the workbench, stored in `cb_section_translation`.
A text left untranslated shows the source.

## Headless

The [data render](./headless.md) keeps sections flat, so a client that knows
nothing of tabs still gets every section in order. Each section carries `tab`
(its title, subtitle, icon and style, or `null`) and `tabGroup`, the id of
its group's first section: sections sharing a `tabGroup` are one group, by
the same rule as the HTML render.
