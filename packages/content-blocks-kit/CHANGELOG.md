# Changelog

All notable changes to `klehm/content-blocks-kit` are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

## [1.9.1] - 2026-12-18

No change in the kit package itself. An edit held back by an invalid field
says why, and fast edits on such a block no longer fail
(`klehm/content-blocks`). The five packages are tagged together.
Still requires `klehm/content-blocks` ^1.8.

## [1.9.0] - 2026-12-17

Still requires `klehm/content-blocks` ^1.8; page references need 1.9, and
on 1.8 the link fields stay plain URL fields. No migration.

### Added

- **The rich-text link dialog lists your pages.** With a host link
  provider, TinyMCE's *Link list* and CKEditor's links list offer its
  targets and store a reference, resolved at render. A host's own TinyMCE
  `link_list` is kept; CKEditor's `link.allowedProtocols` gets `cb-link`
  added. New editor value `links`.

### Changed

- **The link fields take a page reference.** `button`, `button_group`,
  `card`, `gallery`, `image` and `breadcrumb` use the core's `LinkType` when
  it exists: with a host link provider, the editor picks a page instead of
  typing its URL. Stored URLs are untouched. On an older core they stay
  plain URL fields.
- **`SafeLinkConstraint(references: true)`** lets a `cb-link:` reference
  through; the default still refuses it.

## [1.8.0] - 2026-12-15

Requires `klehm/content-blocks` ^1.8 (the `cb_fold` option). No migration:
no field, name or stored value changes.

### Added

- **A gallery of one column.** *Columns* now starts at 1: one picture per
  row in the grid, one per view in the slider, framed between the two arrows,
  which move it one picture at a time (architect's plans, a portfolio piece
  by piece). A one-column grid stays one column on a phone, where wider grids
  drop to two. The default stays 3. The card keeps 2 as its floor: its
  *list* layout is the one-per-row card.

### Fixed

- **A gallery slider caught vertical swipes.** Its track scrolled sideways
  but, with nothing said about the other axis, also up and down as soon as a
  picture stood a fraction of a pixel taller than it: on a phone, a vertical
  swipe started on the gallery moved the gallery, not the page. The track no
  longer scrolls vertically.

### Changed

- **Image: the size fields open from a *Dimensions* link.** Size, custom
  width, the heights per screen, proportions and fit sit in a popover
  attached to the link, which says what is set (*Medium · Original · Cover*)
  while closed. Alignment, link, caption and corners stay in the sidebar.
- **Video: the playback switches open from a *Playback* link** (autoplay,
  muted, controls, loop), the same way.
- **A test building these blocks from a bare form factory** now needs
  `ContentBlocks\Form\Extension\SidebarLayoutTypeExtension` registered,
  beside `TranslatableFieldTypeExtension`; without it the factory refuses
  the options `cb_fold` and `cb_fold_display`.

## [1.7.3] - 2026-12-14

Still requires `klehm/content-blocks` ^1.7.2. No migration.

### Added

- **A full-width image takes a fixed height.** The *full* size now offers
  *Automatic height* and the fixed height with its tablet and mobile values,
  as *custom* does: a photo banner edge to edge (say 335 px on a computer,
  190 px on a phone) no longer needs a custom width, capped at 1920 px, that
  left blank space on wider screens. The image fills the row at that height
  through `object-fit` (*cover* by default). The headless `src` gets the
  height too. An image saved as *full* keeps its automatic height unless an
  editor had turned it off under *custom* before switching to *full*.

## [1.7.2] - 2026-12-14

Requires `klehm/content-blocks` ^1.7.2, for `ResponsiveType`. No migration:
buttons stored before render the same markup.

### Added

- **Button width per viewport.** The button's *Full width* and the button
  group's stacking (*Stack the buttons, full width*) are set per viewport,
  through the core's `ResponsiveType`: text width on desktop and full width
  on a phone, or the other way round. A button full width everywhere keeps
  `cb-kit-btn--block`; on some viewports only it gets `--block-d`,
  `--block-t`, `--block-m`. The group adds `--stack-d` / `--stack-t` and
  keeps `--stack` for mobile. Data keys are unchanged: a plain
  `fullWidth: true` holds for every viewport, a plain `stackOnMobile: true`
  for mobile only.

## [1.7.1] - 2026-12-11

No change in the kit itself. The tab bar of sections shown as tabs follows
the first tab's width (`klehm/content-blocks`). The five packages are tagged
together.

## [1.7.0] - 2026-12-10

### Changed

- **No lazy loading in the first section.** The image block loads eagerly with
  `fetchpriority="high"` there; a gallery its first row or first slide, a card
  block its first row. Everywhere else stays `loading="lazy"`.
- **A full-width image gets `width`/`height`** when the image resolver knows
  the file's size (the media library does), so the page does not jump when it
  arrives. A preset width gets the height scaled from it.
- A host that overrides the `image`, `gallery` or `card` view keeps lazy
  loading everywhere until it reads `block.aboveFold` as the kit's views do.

## [1.6.2] - 2026-12-08

### Added

- **An editor's own SVG in the icon block.** With `options: { custom_svg: true }`
  (off by default) the icon field offers *Custom (SVG file)*: the uploaded file
  is cleaned, inlined and drawn in the block's colour. Needs `image/svg+xml` in
  `content_blocks.upload.allowed_mime_types`; read the security guide's *File
  upload* section first. The headless JSON carries the cleaned drawing as
  `customIconSvg`.
- `SvgIconRenderer` draws any SVG of the host's the same way, whatever its
  format (`render()`), and `cb_kit_custom_icon(path, size)` a stored one.
- **Buttons, button groups and icons follow the block's tablet and mobile text
  alignment**, new in the core. On desktop their own alignment field decides,
  as before.

### Changed

- `custom` is now a reserved icon name. A host `IconProviderInterface` icon
  called `custom` keeps drawing, but can no longer be picked once `custom_svg`
  is on.
- An icon block named `custom` with no such icon draws nothing instead of the
  fallback star.

## [1.6.1] - 2026-12-07

No change in the kit itself. The host can name the exported zip
(`klehm/content-blocks`). The five packages are tagged together.

## [1.6.0] - 2026-12-07

Rounded corners and image heights per viewport, links opening in a new tab,
and the kit blocks in the headless render and the content schema. No
migration.

Requires `klehm/content-blocks` ^1.6: every block implements
`BlockPurposeInterface`, new in the core.

### Added

- **Rounded corners per viewport** on the image and the gallery: the field has
  the desktop / tablet / mobile tabs of a padding, a corner left empty keeping
  the wider viewport's value (kit breakpoints, 768 / 540). Each corner is
  labelled as one (↖ ↗ ↘ ↙) rather than Top / Right / Bottom / Left, given a
  core with the `corners` option of `BoxSpacingType` (an older one keeps the
  side labels). `borderRadius` is now `{desktop, tablet, mobile}`, each
  `{top, right, bottom, left, linked}`; a radius stored before, one set of
  corners, reads as the desktop one in the form, the views and the headless
  JSON (which always hands out the new shape), with no migration. A
  desktop-only image radius renders as before.

- **Open in a new tab** on a card's button, a gallery image's link and the
  image block's link (`newTab`), as the button blocks already had.
- **An image's height per screen.** With a fixed custom height, *Height on
  tablet* and *Height on mobile* (`customHeightTablet`, `customHeightMobile`)
  override it below 768 and 540px; blank inherits. The image then carries
  `--cb-kit-img-h(-t|-m)` instead of an inline `height`, so an image without
  them renders as before.
- **A YouTube or Vimeo link pasted as a video file is refused** with a message
  naming the *Video embed* block, on the field, so the other fields still save.

- **The kit blocks in the headless render** (core 1.6). A block normalizer
  applies the views' guards to the JSON: `rich_text` sanitized, every link
  through the `cb_kit_safe_url` check, the `src` of `image`, `gallery`, `card`
  and the video `poster` through `ImageUrlResolverInterface` with `srcset` /
  `sizes` beside them, and `embedUrl` on `embed`. `html_raw` is sent as stored.
- **Every kit block says what it is for**, through the core's
  `BlockPurposeInterface`, read by the content schema
  (`content-blocks:schema`). A host rewords one for its own site with
  `content_blocks.schema.block_purposes`. **Requires `klehm/content-blocks`
  ^1.6**, where the interface is new.
- **The rich-text field is announced as HTML** in the content schema, with the
  elements it keeps.
- **TinyMCE and CKEditor take an AI proposal through their own API**
  (`cb:field:set`), so the next sync keeps it. The rich-text field declares
  itself HTML to the core's AI actions; `html_raw` opts out of them.
- **The library's alt text fills an empty alt.** The `image` block and the
  gallery items set `cb_alt_field: alt` on their file field, so a file picked
  from a media library brings its alt text along.

## [1.5.0] - 2026-10-20

This release carries, across the three packages: CSS and JS declared by a
block, the add-block picker grouped by category, `block` and `context` in
block views, the public CSS in an optional cascade layer, Publish and Revert
to published choosing their languages, and `lang` on text shown in another
language. No migration.

Requires `klehm/content-blocks` ^1.5: the blocks declare a picker category
and their views call `cb_lang()`, both new in the core.

### Added

- **`kit.css` follows `content_blocks.css_layer`** (`klehm/content-blocks`
  1.5): with a layer configured it is served inside it, like the core's public
  stylesheets, and `cb_kit_stylesheet_url()` carries the layered version. On an
  older core it is served unlayered, as before.

- **Each text element can say its language.** With the translation package's
  `fallback_lang` on, a field still in another language than the page's gets
  `lang` on the element showing it: alert, image and gallery (alt, caption),
  video caption, accordion, breadcrumb, button group, card, list, tabs and
  table. **Requires `klehm/content-blocks` ^1.5** for `cb_lang()`: the floor
  moves with the release.
  
- **The blocks are grouped in the picker.** Each block declares a category
  (`#[AsContentBlock(category: …)]`): *Text* (title, text, rich_text, list,
  alert, table), *Media* (image, gallery, video, embed, icon), *Layout* (card,
  tabs, accordion, divider), *Buttons & links* (button, button_group,
  breadcrumb) and *Advanced* (html_raw). A host moves one with
  `content_blocks.picker.blocks`. **Requires `klehm/content-blocks` ^1.5**,
  where the attribute takes a `category`: the floor moves with the release.

## [1.4.0] - 2026-10-12

This release carries, across the three packages: theme variables in the
colour palette (`var(--brand, #hex)`, or a bare `var(--brand)` whose provider
hands the current hex from the host's back office), and colour fields shown
as swatches instead of a text dropdown.

Requires `klehm/content-blocks` ^1.4: the rich-text editors read a colour's
swatch through `ColorPaletteRegistry::swatch()`, new in the core.

### Added

- **Theme variables in rich text.** The `rich_text` sanitizer keeps a
  `var(--name, …)` colour, which CKEditor writes when the palette declares one.
  TinyMCE, whose swatches only take hex, writes the variable's hex fallback,
  and skips a variable without one. A palette entry's `swatch` is used first,
  and CKEditor gets it as the fallback of a bare `var()`.

## [1.3.1] - 2026-10-05

No change in the kit itself. Fixes a block form that saved nothing while one
of its required fields was empty (`klehm/content-blocks`). The three packages
are tagged together.

## [1.3.0] - 2026-10-05

This release carries, across the three packages:

- **A narrower builder** (`klehm/content-blocks`). `content_blocks.structure`
  turns the builder into a stack of blocks (`sections: hidden`), a skeleton
  to fill (`sections: fixed`) or locks the columns (`columns: false`), per
  area if the host wishes; `content_blocks.styling: false` drops the free
  styling fields. See `docs/guide/builder-structure.md`.
- **Import and Export, each on its own** (`klehm/content-blocks`):
  `enable_import` and `enable_export` on `ContentAreaType`.
- **Routes mounted where they belong on Symfony 7.4+** (all three packages):
  a new app's `routing.controllers` import no longer remounts the packages'
  controllers at the root.

### Fixed

- **On Symfony 7.4+, the `kit.css` route was mounted at the root** instead of under
  the prefix of the route file the host imports: a new app's
  `config/routes.yaml` imports `routing.controllers`, which picked up the
  autoconfigured controllers a second time. They are no longer autoconfigured.

## [1.2.0] - 2026-09-29

This release carries, across the three packages:

- **Content from code** (`klehm/content-blocks`).
  `ContentManipulatorInterface` adds, moves, duplicates and deletes sections,
  columns and blocks the way the builder does, for fixtures, migrations and
  seed commands.
- **Server-side events** (`klehm/content-blocks`). Before/after pairs around
  publish, discard, block save and block delete; a *before* listener can
  refuse the action, and the builder says why.
- **Translation** (`klehm/content-blocks-i18n`). Publish one language from the
  workbench, replace images and videos per language, carry translations
  through section templates and the clipboard, an opt-in locale fallback
  chain, hreflang links, and a translation-only change can now be published
  from the builder.

No database migration. `klehm/content-blocks-i18n` 1.2 requires
`klehm/content-blocks` `^1.2`: carrying translations through section
templates and the clipboard is on by default, never missing. A host
that copied `builder/shell.html.twig` or `launcher.html.twig` should switch to
`cb_has_unpublished_changes(area)`. The three packages are tagged together.

### Added

- **Image and video files are translatable.** `src` on `image`, `gallery`,
  `card` and `video`, and the video's `poster`, carry `cb_translatable`. With
  `klehm/content-blocks-i18n`, an editor can replace them for one language in
  the workbench; without it, nothing changes. Stored block data is unchanged.

## [1.1.0] - 2026-09-28

This release carries two changes:

- **Fixed: concurrent section saves** (`klehm/content-blocks`). Two
  section-setting autosaves in quick succession could overlap, and the older
  one could overwrite the newer. The section sidebar now sends one save at a
  time.
- **Added: host-supplied translation locales** (`klehm/content-blocks-i18n`).
  The new interface
  `ContentBlocks\I18n\Locale\TargetLocalesProviderInterface` lets a host
  service supply the locales editors translate into, for example from the
  database. The default implementation,
  `ContentBlocks\I18n\Locale\ConfiguredTargetLocalesProvider`, keeps reading
  `content_blocks_i18n.locales`.

No change in the kit itself. Nothing to migrate. The three packages are
tagged together.

## [1.0.0] - 2026-09-23

The first stable release, with `klehm/content-blocks` 1.0.0. No code change
since 1.0.0-RC17. What the [backward compatibility](https://klehm.github.io/content-blocks-project/guide/backward-compatibility) page lists for
`klehm/content-blocks-kit` is stable until 2.0.

### Changed

- **`klehm/content-blocks` is required at `^1.0`**, the stable line.

## [1.0.0-RC17] - 2026-09-23

### Security

- **Configuring `html_raw` switched it on.** The config tree defaulted
  `enabled` to `true`, so an entry that only set `defaults` or `options` (or
  `html_raw: ~`) registered the raw-HTML block. `enabled` now has no default:
  absent, a block is on, except `html_raw`, which needs `enabled: true`.
- **`rich_text` rendered stored HTML unsanitized.** The editor was the only
  filter, and a direct POST, an import, a section template or a translation
  skipped it: any editor could store script run by every visitor and by the
  admins previewing the page. The view now sanitizes at render with
  `symfony/html-sanitizer` (new dependency) — safe elements, `class`, and a
  `style` reduced to formatting properties. Redefine the service
  `content_blocks_kit.rich_text_sanitizer` to change the policy.
- **Kit links accepted `javascript:` URLs.** Button, button group, image,
  gallery, card and breadcrumb links now keep only http(s), `mailto:`, `tel:`
  and scheme-less URLs, at render (`cb_kit_safe_url`) and on save
  (`SafeLinkConstraint`).
- **Title, text, divider and icon colours** go through the core's
  `cb_css_color()`, so a stored value carrying CSS declarations is dropped.
  Needs the matching core release.
- **Editor scripts are pinned and checked.** TinyMCE loads from
  `tinymce@7.9.3` instead of the floating `tinymce@7`, and both default CDN
  files (TinyMCE, CKEditor script and stylesheet) carry a Subresource
  Integrity hash, so a changed file on the CDN is refused. A host `script_url`
  or `style_url` carries none.
- **Editor image uploads post the area** they are for, which the core's upload
  endpoint now checks rights on.
- **`twig/twig` is required at `^3.27`.**

### Changed

- **`klehm/content-blocks` is required at `^1.0.0-RC17`**, the first core
  release with `StaticAssetResponse`, which serves `kit.css`.
- **`symfony/ux-live-component` is required at `^2.36 || ^3.0`**, the versions
  the browser suite runs on, and `symfony/console`, `symfony/routing` and
  `symfony/options-resolver` are declared.
- **`RichTextEditorInterface::getName()` and the blocks' `getType()`,
  `getLabel()` and `getIcon()` are instance methods**, following the core. A
  host subclass or editor of your own drops `static` from them. A kit
  subclass's `getType()` is still read while the container compiles, so it must
  return a constant.
- **Collections open folded.** Every kit collection (gallery, tabs, accordion,
  card, list, button group, breadcrumb, table columns, rows and cells) sets
  `cb_open_entries: none`: the sidebar opens on the entries' headers. An
  entry added or duplicated still opens. Needs the matching core release.

### Fixed

- **Two one-at-a-time accordions with as many items were linked**: they
  shared a `<details name>`, so opening a panel in one closed the other. The
  group is now named after the block.
- **`tabs` changed its markup on every render** (a `random()` id), which
  defeated HTTP caching and byte-for-byte comparisons. The id comes from the
  block.
- **A misspelled key under `content_blocks_kit.blocks` configured nothing,
  silently.** An unknown type now fails when the container is built, with the
  closest match. Valid keys are the kit's types and the types of registered
  kit subclasses; a key naming a block that is not a kit block is refused too.
- **The kit tokens could not be set site-wide.** They were declared on the
  components themselves, and `.cb-kit-btn` redeclared two of them with a real
  specificity: since `kit.css` loads in the body, after the host's stylesheet,
  the documented override lost. They are declared once on `:where(:root)`, so
  `:root` or any container sets them.
- **`--cb-kit-border` drives the divider, card, table and accordion rules and
  the gallery arrows**, as documented; card, table and accordion lines were a
  lighter hard-coded grey (`#e5e7eb`) and are now the token's `#d1d5db`.
  Breadcrumb links follow `--cb-kit-primary`.
- **YouTube links** with `v=` after another parameter (`watch?feature=share&v=`),
  `/live/` and `youtube-nocookie.com` embeds are recognised.

### Added

- **`cb_kit_stylesheet_url()`**: the `kit.css` URL with its content hash,
  cached for a year by browsers and CDNs and replaced by the next upgrade. A
  plain `path('content_blocks_kit_asset_css')` still works, revalidated every
  five minutes (it was re-downloaded every hour, and could stay stale as long).
  Needs the matching core release.
- **Captions on `video`.** A WebVTT file (path or URL) and its language render
  as a default `<track kind="captions">`. Both are translatable, so each
  language can have its own file. A path rather than an upload: a `.vtt` file
  sniffs as `text/plain`, and a track served as such is refused by browsers.
- **Accessible names in every language.** The gallery's arrows, the breadcrumb
  landmark, an untitled tab and an untitled embed were named in English; they
  are translated (`cb_kit.front.*`, English and French).
- **A linked image always names its link.** With no alt text, the link was
  empty for a screen reader. It is now labelled by the caption, else by its
  target.

## [1.0.0-RC16] - 2026-09-21

Version bump only — no functional change in `klehm/content-blocks-kit`. The tag is cut
across the monorepo so the three packages stay installable as one set; this
candidate's change is in `klehm/content-blocks`: collection entries fold in the
sidebar, which every kit block with a list (gallery, tabs, accordion, card,
button group, breadcrumb) picks up, and redundant inline spacing variables are
no longer emitted. No migration, nothing to wire.

## [1.0.0-RC15] - 2026-09-21

Version bump only — no functional change in `klehm/content-blocks-kit`. The tag is cut
across the monorepo so the three packages stay installable as one set; this
candidate's change is in `klehm/content-blocks`: the sidebars are laid out in
tabs and panels, with icon choices. No migration, nothing to wire. A kit block
field can use the new `cb_group`, `cb_panel` and `cb_icons` options.

## [1.0.0-RC14] - 2026-09-17

Version bump only — no functional change in `klehm/content-blocks-kit`. The tag is cut
across the monorepo so the three packages stay installable as one set; this
candidate's change is in `klehm/content-blocks`: an expired session is told
apart from a save. No migration, nothing to wire.

## [1.0.0-RC13] - 2026-09-17

Version bump only — no functional change in `klehm/content-blocks-kit`. The tag is cut
across the monorepo so the three packages stay installable as one set; this
candidate's change is in `klehm/content-blocks`: section display per viewport,
a slider display, and an order per viewport. No migration, nothing to wire.

## [1.0.0-RC12] - 2026-09-17

### Fixed

- **`assets/package.json` declares a `version`.** Yarn 1 refused a `file:`
  link to the kit's assets without one (`invalid package version ""`).
- **A table, card or list added and never edited can be translated.** The fix
  is in the core (collection entry ids at creation); the kit's fields were
  already tagged.

### Added

- **A `button_group` block**: one to three buttons in a row, each with its text,
  link, style and new-tab option, sharing one size and alignment. They wrap
  together, and *Stack on mobile* gives each its own full-width line under
  540px. Texts and links are translatable. `options.max_items` (default 3)
  changes the cap; `choices.variant` reaches every button. Styled by `kit.css`
  (`cb-kit-btn-group*`).

## [1.0.0-RC11] - 2026-09-17

### Added

- **A `video` block** for a self-hosted file in a native `<video>`: upload or
  pasted path, optional poster (through `cb_image()`), autoplay, loop, muted,
  controls, size, alignment and a translatable caption. Autoplay is always
  muted and inline, because browsers refuse unmuted autoplay. Without autoplay
  the controls stay on, or the video could never be started. YouTube and Vimeo
  stay with `embed`. Uploading needs `video/mp4` / `video/webm` in the core's
  `upload.allowed_mime_types` (not in the default list), and pasting a path
  works without it. Styled by `kit.css` (`cb-kit-video*`). Enabled by default:
  `content_blocks_kit.blocks.video.enabled: false` removes it.

- **An aspect ratio on `image`.** The new `ratio` field (original, 16:9, 4:3,
  3:2, 1:1, 3:4) shapes the image with `aspect-ratio` and crops it with the
  existing *Fit*. A fixed custom height wins over it. Values are `W-H`, so
  `content_blocks_kit.blocks.image.choices.ratio` can add one (`21-9`); the
  figure carries `cb-kit-image--ratio-<value>`.

### Changed

- **`image` at *Full width* fills its column.** The image is now
  `width: 100%` rather than its file's own width capped at the column, so a
  photo narrower than the column is scaled up to it.

## [1.0.0-RC10] - 2026-09-16

Version bump only — no functional change in `klehm/content-blocks-kit`. The tag is cut
across the monorepo so the three packages stay installable as one set; this
candidate's change is in `klehm/content-blocks-i18n`: the translation
workbench's preview can be resized. No migration, nothing to wire.

## [1.0.0-RC9] - 2026-09-16

Version bump only — no functional change in `klehm/content-blocks-kit`. The tag
is cut across the monorepo so the three packages stay installable as one set;
this candidate's changes are in `klehm/content-blocks` (a "View page" link in
the builder, empty Twig blocks for host additions, `section.initial_settings`)
and `klehm/content-blocks-i18n` (per-language page links and a back-URL seam in
the workbench). No migration, no new Stimulus controller.

## [1.0.0-RC8] - 2026-09-16

Version bump only — no functional change in `klehm/content-blocks-kit`. The tag
is cut across the monorepo so the three packages stay installable as one set;
this candidate's changes are in `klehm/content-blocks`: the host chooses where
the routes are mounted, and adding or deleting a section no longer reloads the
preview. No migration. A host that **overrides the core's
`builder/shell.html.twig`** adds `data-cb-api-base`: see the core CHANGELOG and
the [upgrade guide](https://klehm.github.io/content-blocks-project/guide/upgrade).

## [1.0.0-RC7] - 2026-09-14

Version bump only — no functional change in `klehm/content-blocks-kit`. The tag
is cut across the monorepo so the three packages stay installable as one set;
this candidate's change is in `klehm/content-blocks` and
`klehm/content-blocks-i18n`: every join column is now named explicitly, so the
schema no longer depends on the host's Doctrine naming strategy. **Hosts on
Doctrine's default naming strategy** get a `cb_section` column rename from
`doctrine:migrations:diff`: see the core CHANGELOG and the
[upgrade guide](https://klehm.github.io/content-blocks-project/guide/upgrade).

## [1.0.0-RC6] - 2026-09-14

Version bump only — no functional change in `klehm/content-blocks-kit`. The tag
is cut across the monorepo so the three packages stay installable as one set;
this candidate's changes are in `klehm/content-blocks` (undo/redo, the
navigator, bundle-owned rows through export/import) and
`klehm/content-blocks-i18n` (translations through export/import). **The core
needs a migration** (`cb_action_log`): see its CHANGELOG and the
[upgrade guide](https://klehm.github.io/content-blocks-project/guide/upgrade).

## [1.0.0-RC5] - 2026-09-10

### Added

- **`CrossRequestStateTest`** — a guard that fails when a class in the kit keeps
  mutable state without being either resettable or declared as not
  request-scoped, plus an explicit assertion that every shipped block type is
  stateless. That last one is the point: a block type is a **shared service**,
  one instance answering `buildForm()` and `getDefaultData()` for every block of
  that type on every page, so a block that remembers anything about what it last
  rendered hands it to the next visitor under a worker runtime. The 17 shipped
  blocks were already clean; this is what keeps the eighteenth honest. See the
  [worker mode guide](https://klehm.github.io/content-blocks-project/guide/worker-mode).

## [1.0.0-RC4] - 2026-08-31

Version bump only — no functional change in `klehm/content-blocks-kit`. The tag
is cut across the monorepo so the three packages stay installable as one set;
this candidate's fix is in `klehm/content-blocks` — the published page no longer
changes while someone edits it. **It needs a migration**: see that package's
CHANGELOG and the [upgrade guide](https://klehm.github.io/content-blocks-project/guide/upgrade).

## [1.0.0-RC3] - 2026-08-24

### Fixed

- **A subclassed block now receives its configuration.** `options`, `choices`
  and `defaults` were wired while the bundle registered its own block services —
  which meant they reached every block *except* the ones a host had extended,
  since extending one requires switching the kit's service off (two services
  cannot claim a single type id). The subclass came up autowired with the
  constructor defaults, and its whole YAML applied to nothing. Nothing said so:
  the config was valid, it just had no addressee. A compiler pass now hands the
  config to anything tagged as a block type whose class extends
  `AbstractKitBlock`, keyed by `getType()` — the same identity the config is
  keyed by. Whatever was set explicitly (the bundle's own registrations, a host
  wiring a block by hand) keeps the last word.

  This is what makes the RC2 `choices` map useful where it matters: adding a
  *field* still needs a subclass, and until now subclassing cancelled the
  configuration. A subclass that renames its type is configured under the new
  id, which falls out of keying on `getType()` rather than on the parent class.
- **`table` no longer starts on an alignment it refuses.** `defaults()` still
  returned `align: left` and `align: right` after the RC1 rename to
  `start`/`end` went through `TableColumnType` and the template: a new table
  opened with two columns its own `<select>` could not represent, the second
  rendering left while announcing right. Every block's coded defaults are now
  confronted with its own form's choice fields — collections walked through
  their `entry_type` — so the whole family of drifts fails a test instead of
  waiting to be seen.

## [1.0.0-RC2] - 2026-08-14

### Added

- **`choices` can now replace a block's choice set, not just narrow it.** The
  option reads its value in one of two shapes, told apart by whether you wrote a
  list or a map — no flag to set:

  ```yaml
  content_blocks_kit:
      blocks:
          button:
              choices:
                  size: [md, lg]                                  # list → restrict, as before
                  variant: { ghost: 'Ghost', primary: 'Primaire' } # map  → replace, and add
  ```

  Labels go through the field's translation domain, so a translation key is
  resolved and a literal string comes out as written. Validation accepts the
  **union** of the coded values and the configured ones: a value you added
  passes its own form, and content saved with a value you have since hidden
  stays valid.

  Restricting behaved this way already; what did not work — and failed silently,
  by falling back to the full coded set — was trying to *add* through the list
  form. That fallback is kept (an empty `<select>` is worse than an unfiltered
  one) but is now documented as the signal that you wanted the map form.

- **`AbstractKitBlock::describeConfigured()`**, the as-built counterpart of
  `describe()`. `content-blocks-kit:blocks` reads it for its human output, so
  the command now shows the block as *this app* configured it and names the
  fields that were overridden. The `--format=json` half stays on the coded
  schema, since it feeds the reference pages that describe the kit as shipped.

- **`cb_kit_token()`** Twig function, used by the kit's views wherever a choice
  value becomes a CSS class.

- **`IconProviderInterface` + `IconRegistry`** — icons are now contributable.
  An implementation returns `name => inner SVG markup` and is autoconfigured, so
  declaring the service is the whole opt-in; the glyph appears in the `icon`
  block's picker with no config at all, and reusing a shipped name replaces that
  glyph. The kit's wrapper (viewBox, sizing, `currentColor`) stays in charge, so
  a contributed icon looks like one of the family.

  This exists because `icon.name` was the one field where widening `choices`
  would have made things *worse*: a name with no glyph made `cb_kit_icon()`
  return nothing, the view's `{% if %}` fail, and the block render as literally
  no markup. Names and glyphs have to arrive together, which config alone cannot
  do. The view also falls back to a real glyph now, so stored data naming an
  icon that has since gone still renders something.

- **`asset:<path>` in the rich-text editor options.** A versioned asset's URL
  carries a digest — `/assets/styles/wysiwyg-8f3a2c.css` — that no static YAML
  file can spell and that changes on every build, and `asset()` only exists in
  Twig. Any string in `options` may now be written `asset:<path>` and is
  resolved through the host's asset packages, at any depth: `script_url`,
  `style_url`, and anything inside `config` — `content_css` above all, since an
  editing surface is supposed to look like the published page. A value without
  the prefix is untouched; an `asset:` value with no asset packages configured
  raises rather than emitting a URL that would 404 inside the editor chrome.
  Needs `symfony/asset` — AssetMapper does not pull it in on its own.
- **`options.script_url` / `options.style_url`**, replacing `cdn_url` /
  `cdn_style_url`, which read as "another CDN" while their whole point was
  self-hosting. The old names still work, and lose to the new ones when both
  are set.
- **A `cb-rich-text:configure` event**, fired on the field wrapper by both
  editor controllers once the config is merged and before the editor is
  created. `detail.config` is the live object, so a host adds what JSON cannot
  carry — a `setup` callback and the custom buttons it registers, a plugin
  instance, a stylesheet list only a bundler knows — from its own admin entry,
  with no controller to fork and no editor adapter to write. The two existing
  protections still apply after it: the autosave write-back runs before a
  host's `setup`, and the upload adapter is appended after a replaced plugin
  list.

### Changed

- **Kit views no longer re-list their coded choice values.** Seven templates
  each carried an inline whitelist (`variant in ['primary', 'secondary',
  'outline', 'link'] ? variant : 'primary'`) that had to be kept in step with
  `choiceFields()` by hand — and that quietly swapped a configured value back
  for the coded default, making the config above pointless. They now pass the
  stored value through `cb_kit_token()`, which checks its *shape* (a single
  `[A-Za-z0-9_-]` token) rather than its membership in a list. A malformed value
  still falls back; an unknown-but-valid one renders, which is what gives the
  host's CSS something to hook onto.

  Two deliberate exceptions:

  - **`title.tag` stays closed.** It becomes the HTML element, so widening it
    would let configuration decide what markup the kit emits. Adding a tag means
    overriding that template.
  - **Values that drive behaviour land on a fallback branch** — the `gallery`
    slider carries a Stimulus controller, `list` renders `<ol>` only for
    `numbered`, `alert` glyphs come from the kit's own icon set. They keep their
    class, so they are still stylable, but going further needs a view override.

- **`image` sizes now carry a class**, `cb-kit-image--size-<value>`, alongside
  the alignment one. Additive for the coded sizes; the point is that a size
  added through config maps to no preset pixel width, so without a class it
  reached the markup as nothing at all — offered in the picker, invisible on the
  page. Every one of the kit's 18 choice fields is now covered by a test that
  renders an added value, so the reference table in the docs cannot drift.

- **A block whose default is no longer offered starts on the first value that
  is.** Previously a host who replaced `variant` without also setting
  `defaults.variant` got every new button on the kit's coded default — a value
  absent from their own dropdown and unstyled on the page. This only moves a
  default that the resolved choice set does not contain, so a block whose config
  still includes its default is untouched.

### Fixed

- **BREAKING (markup) — the `tabs` block no longer inlines its own CSS.** It was
  the one block that shipped a `<style>` tag per instance, with hardcoded colors
  and an active-tab rule keyed on the instance's random id — specificity (1,4,0)
  under a name a host could not even predict, so retheming it meant
  `!important`. The styling moved into `kit.css` next to every other block, and
  the markup became `radio → label → panel` repeated inside a wrapping flex row,
  which reduces the whole behaviour to two static rules
  (`:checked + label`, `:checked + label + panel`) with class-only specificity.
  What changes for a host: the classes are now `cb-kit-tabs`, `cb-kit-tabs__tab`
  and `cb-kit-tabs__panel` (they were `cb-block-tabs*`), the `cb-block-tabs__nav`
  and `cb-block-tabs__panels` wrappers are gone, and the block reads the
  `--cb-kit-tabs-*` tokens documented with the rest. Keyboard navigation
  improves on the way through: the radios stay focusable, so a tab set is
  operable with the arrow keys and the focus ring is drawn on the label.

## [1.0.0-RC1] - 2026-08-13

The first release candidate for 1.0. The public surface is frozen as
described in the [backward compatibility](https://klehm.github.io/content-blocks-project/guide/backward-compatibility)
page: what is listed there is stable until 2.0, and anything marked
`@internal` is outside the promise. Report anything this candidate
breaks before the stable tag.

### Changed

- **Subclassing a kit block is now a documented contract, not a happy accident.**
  The 17 block classes are non-final on purpose: when a host needs one extra
  field, a different default or a narrower choice set, the supported route is to
  disable the kit's service (`blocks.<type>.enabled: false`), subclass the block
  and keep its `getType()`. `AbstractKitBlock`'s `choiceFields()`, `defaults()`
  and `describe()` are covered by semver as extension points. Note
  `getDefaultData()` is `final` — it merges `defaults()` with the host's
  `blocks.<type>.defaults` config, so new keys go in `defaults()`.
- **The kit's seven `--cb-kit-*` content tokens are documented** with their
  defaults and the zero-specificity `:where()` scope that makes them overridable
  from a host stylesheet without `!important`. They style the published page and
  are unrelated to the `--cb-*` tokens that theme the builder chrome.
- **BREAKING — `Block.data` key unification (road to v1.0).** The same concept
  was stored under different keys across blocks; they are reconciled here so the
  persisted schema is a coherent public contract. Renames:
  - link / URL is now **`url`** everywhere: `image.link`, `gallery` item `link`,
    `button.href`, `card` item `buttonUrl` → `url`.
  - `card` item `buttonLabel` → **`buttonText`**.
  - `alert.message` → **`content`**.
  - `tabs.tabs` (collection wrapper) → **`items`** (consistent with every other
    collection block).
  - `table` column `align` values `left`/`right` → **`start`**/**`end`** (matching
    the `start/center/end` vocabulary used by image/button/icon; `center` unchanged).

  Existing rows must be migrated — see the reference Doctrine migration
  `Version20260715120000` in both sandboxes (decode → rename → encode, reversible,
  handles nested collection items). Host `content_blocks_kit.blocks.<type>.defaults`
  / `choices` config keyed by an old field name must be updated to the new name.

  Accepted (documented) exceptions, not renamed: `title` block keeps `text` for its
  heading content (composite blocks use `title` for a sub-heading — different role);
  `icon.size` stays an integer (px) while `size` elsewhere is an enum; `src`/`fit`
  keep their conventional HTML/CSS spellings.

### Added

- **Every image the kit renders goes through the core's
  `ImageUrlResolverInterface`.** `image`, `gallery` items and `card` media now
  resolve their source through `cb_image()` instead of printing it raw, so a
  host that aliases the interface (CDN, LiipImagine…) gets `srcset`/`sizes` in
  all three without overriding a template. The `image` block passes the display
  width it already computed — the preset (sm=400, md=800, lg=1200) or the custom
  width, plus the pinned height when there is one; the fluid views pass none and
  leave `sizes` to the resolver.

  With no resolver wired the default is passthrough, so **the rendered markup is
  unchanged** — no `srcset`, no `sizes`, the stored source as-is. The kit gains
  no dependency: the seam and its default live in `klehm/content-blocks`.
- **`rich_text` picks its editor: TinyMCE (default) or CKEditor 5.** One block,
  a pluggable adapter — not one block per editor. Whichever editor runs, the
  block stores the same `{ content: "<html>" }`, so the editor is a display-time
  choice and switching it is a config change rather than a data migration.
  Encoding a vendor name in `cb_block.type` would have made it one, and would
  have asked the person writing the page to answer a question that belongs to
  whoever installed the site.

  ```yaml
  content_blocks_kit:
      blocks:
          rich_text:
              options:
                  editor: ckeditor   # tinymce (default) | ckeditor | a host's own
                  cdn: true          # false → the host bundles the editor itself
                  cdn_url: null      # or point at a self-hosted build
                  uploads: true      # image button wired to the builder endpoint
                  config: {}         # merged over the coded init config, host wins
  ```

  Existing installs are unaffected: the defaults are the behaviour that shipped
  before, down to the same TinyMCE CDN URL.

  - **Images go through the builder's own endpoint.** Both editors upload to
    `/_content-blocks/upload` with the builder's CSRF token, so a picture pasted
    into rich text lands in the same storage, under the same size cap and MIME
    allow-list, as one added through the `image` block. TinyMCE gets an
    `images_upload_handler` plus a file picker; CKEditor gets a custom upload
    adapter mapping the endpoint's `{ url }` onto the `{ default }` it expects.
  - **Loading the editor is the host's call.** CDN by default so a fresh install
    works with nothing to build; `cdn_url` to self-host the same build under a
    strict CSP; `cdn: false` to bundle it and let the kit load nothing. If the
    global is missing, the block says so precisely in the console and leaves the
    plain textarea holding the HTML — the content stays editable either way.
  - **`options.config` merges over the coded init config** in the browser:
    objects key by key, arrays and scalars replaced. Two things survive the
    merge on purpose, because losing them costs data rather than looks — the
    write-back that keeps autosave in sync (a host `setup` callback runs after
    it, not instead of it), and the upload adapter, which outlives a replaced
    plugin list.
  - **A third editor is a service away.** `RichTextEditorInterface`
    (autoconfigured, resolved through `RichTextEditorRegistry`) plus a Stimulus
    controller makes Quill, Trix or an in-house editor selectable as
    `options.editor: <name>`; `AbstractRichTextEditor` hands over the shared
    option handling. The form theme renders whatever controller and values an
    adapter names, so it never learns any editor's name.

  Hosts selecting CKEditor must enable the new `cb-ckeditor` controller in
  `assets/controllers.json` (Flex writes it on install).

- **Translatable fields declared across the block set.** 29 fields are tagged
  `cb_translatable` (the core's convention): prose — headings, body copy, item
  labels, alt text, captions — and link targets, since a localized site
  routinely points at `/fr/contact`. Enums, colors, sizes and uploaded assets
  are deliberately left untagged: they are the same in every language, and
  swapping an image per locale is an asset decision rather than a translation.

  Purely declarative. The kit gains no behaviour from it and no rendered output
  changes; it means a satellite translation package finds an annotated field set
  on day one instead of 17 blocks nobody marked up.

## [0.1.0-beta.7] - 2026-07-10

### Added

- **Twelve new self-contained blocks:** `button`, `gallery` (grid + slider),
  `card` (grid + list), `list` (bullet/check/numbered), `icon` (shipped icon
  set), `alert`, `divider`, `accordion` (native `<details>`, zero JS), `table`,
  `embed` (YouTube/Vimeo via `cb_embed_url()`), `breadcrumb`, `html_raw`. All
  render neutral `cb-kit-*` markup — no Tailwind/Bootstrap/LiipImagine/icon
  library — styled by a single shipped stylesheet served at the public route
  `content_blocks_kit_asset_css` (include it once in the host layout).
- **`image` gains sizing controls:** size preset (small/medium/large/full) or a
  custom width + optional exact height with object-fit, plus alignment, link,
  caption and per-corner radius. Custom fields reveal via the core
  `cb-condition` controller. Still a plain `<img>` (no image-processing dep).
- **Host-configurable per-block surface:** `content_blocks_kit.blocks.<type>.{enabled,
  options, choices, defaults}`. `enabled:false` un-registers the service (never in
  the picker); `options` are block-level knobs (e.g. `gallery`/`card` `max_columns`);
  `choices` is a per-field allow-list that restricts/reorders a `ChoiceType`
  (falls back to the full set if empty/all-invalid, and validation keeps the full
  coded superset so restricting the picker never invalidates stored data);
  `defaults` overrides a block's initial field values. `AbstractKitBlock` declares
  the coded schema once (`choiceFields()` / `defaults()`), consumed in `buildForm()`
  via `choices()` / `choiceConstraint()`; gating + merge live in the pure,
  unit-tested `resolveBlocks()`.
- **`content-blocks-kit:blocks [type]` command** documents every block's options,
  choice fields (default marked) and data defaults, read from `describe()` so it
  never drifts from the code.
- **`html_raw` is disabled by default** (`ContentBlocksKitBundle::DEFAULT_DISABLED`).
  It renders `{{ html|raw }}` and so trusts its editors — opt in explicitly with
  `content_blocks_kit.blocks.html_raw.enabled: true`.
- **`title` and `text` gain a palette text color** (core `PaletteColorType`), the
  same named colors as icon/divider and the TinyMCE swatches. `title` also gets a
  **visual size decoupled from the semantic tag** — a `<h2>` can render at h1 size.
- **`IconSet`** — ~24 inline SVG icons shipped with the kit (`cb_kit_icon()`),
  and **`EmbedExtension`** (`cb_embed_url()`, YouTube/Vimeo).
- Kit now has its own PHPUnit + Vitest setup (path repository to the sibling
  core so it tests against the monorepo's current core), gating the split.

### Fixed

- **The bundle could not boot on a Webpack Encore host.** `prependExtension()`
  registered `assets/` under `framework.asset_mapper.paths` unconditionally, which
  *enables* a component the kit never required — `FrameworkExtension` then threw at
  container build. Now guarded by `class_exists()`, same as the core bundle. Encore
  hosts link the kit's assets as a local npm package
  (`@klehm/content-blocks-kit@file:vendor/klehm/content-blocks-kit/assets`) and read
  `cb-tinymce` / `cb-gallery` from `assets/package.json` through
  `@symfony/stimulus-bridge`.

### Changed

- **TinyMCE bridge hardened** (`cb-tinymce`): re-parents the aux popup/modal
  container into the builder `<dialog>` (top layer), keeps `data-live-ignore` +
  `editor.save()`-before-bubble autosave sync, adds a drag-resize status bar,
  and seeds the color swatches from the ContentBlocks palette (via the core
  `cb_color_palette()` Twig function), falling back to a standard web palette.
- Color fields on kit blocks use the core `PaletteColorType` (palette dropdown
  + custom picker), storing a plain `#hex`.
- **Upload brick moved to the main package.** `ContentBlocks\Kit\Storage\*` (FileStorageInterface, LocalFileStorage, NullFileStorage), the kit `UploadController`, `FileStorageAssetResolver` and the `cb-file-upload` Stimulus controller now live in `klehm/content-blocks` (`ContentBlocks\Storage\*`, `ContentBlocks\Controller\UploadController`, `ContentBlocks\Asset\FileStorageAssetResolver`). Update your service wiring to the new namespaces — or drop it entirely in favor of the `content_blocks.upload` bundle config — and move the `cb-file-upload` entry in `assets/controllers.json` from `@klehm/content-blocks-kit` to `@klehm/content-blocks`. The kit's `config/routes.php` is kept as a no-op so existing route imports don't break.
- **`ImageBlock` uses the core `ImageUploadType`.** The hidden `src` field + `image_theme.html.twig` form-theme override are replaced by the main package's upload widget; the kit no longer ships a form theme for the image block.

## [0.1.0-alpha.12] - 2026-06-08

### Changed

- **Kit blocks opt into preview hot reload.** `TextBlock`, `TitleBlock`, `ImageBlock`, `RichTextBlock` and `TabsBlock` now return `true` from `supportsPreviewHotReload()` — their views are static or CSS-only, so the builder refreshes them in place after an edit instead of reloading the whole preview iframe. The upload widget and TinyMCE run in the edit form, never in the rendered view, so `image` / `rich_text` qualify too. Requires `klehm/content-blocks >= 0.1.0-alpha.12`.

## [0.1.0-alpha.11] - 2026-05-19

### Added

- **`FileStorageInterface` gains `isStoredPath`, `read`, and `uploadFromString` methods.** Powers the new JSON Import / Export flow in `klehm/content-blocks` — the exporter detects asset references inside block data, embeds them as base64, and the importer re-materializes them on the host's storage. `LocalFileStorage` and `NullFileStorage` ship with implementations.
- **`FileStorageAssetResolver`.** A bridge that adapts `FileStorageInterface` to the new `ContentBlocks\Asset\AssetResolverInterface` in the main package, auto-aliased so import / export works out of the box for any host that already wires up file uploads.

### ⚠ Breaking changes

- Custom implementations of `FileStorageInterface` must add `isStoredPath`, `read`, and `uploadFromString`. Return `false` / `null` / throw a `LogicException` respectively if your backend does not support these — the main package degrades gracefully (export will skip assets, import will refuse base64 payloads loudly).

## [0.1.0-alpha.10] - 2026-05-19

### Added

- **ImageBlock: width and height range sliders.** Two new `RangeType` fields (0–1200 px, step 10) sit under "Alternative text" in the block sidebar. The view template applies them as HTML `width` / `height` attributes and an inline `style` when non-zero, falling back to the image's natural size when both are 0. Sliders use the companion `klehm/content-blocks` range widget — bounds visible underneath the track, live numeric readout next to the label.

## [0.1.0-alpha.9] - 2026-05-19

Version bump only — no functional changes in `klehm/content-blocks-kit`. The companion `klehm/content-blocks` package adds a cards-grid form theme for `LiveCollectionType` fields (so multi-item blocks like gallery / accordion render as a grid rather than a stacked fieldset), makes the type-picker popover scroll past 160 px, and fixes the sidebar staying attached to a deleted element. See the `content-blocks` CHANGELOG for details.

## [0.1.0-alpha.7] - 2026-05-19

Version bump only — no functional changes in `klehm/content-blocks-kit`. The companion `klehm/content-blocks` package adds a horizontal-align option for blocks (revealed when a `maxWidth` is set), wires a configurable section `maxWidth` default (1320 px, exposed as `content_blocks.section.default_max_width`), and drops the redundant section-sidebar title. See the `content-blocks` CHANGELOG for the upgrade notes — including the new `cb-block-styling-form` controller to register in `assets/controllers.json`.

## [0.1.0-alpha.6] - 2026-05-18

Version bump only — no functional changes in `klehm/content-blocks-kit`. The companion `klehm/content-blocks` package replaces the sidebar tabs with two always-visible groups, dedupes no-op autosaves (no more redundant iframe reloads), and conditionally hides the section `maxWidth` field. See the `content-blocks` CHANGELOG for the upgrade notes.

## [0.1.0-alpha.5] - 2026-05-18

Version bump only — no functional changes in `klehm/content-blocks-kit`. The companion `klehm/content-blocks` package ships a substantial builder UI refactor (permanent sidebar, autosave, removal of the `horizontalAlign` styling option, outline preservation across iframe reloads). Tags are kept in sync across the two packages for monorepo coherence; see the `content-blocks` CHANGELOG for the upgrade notes.

## [0.1.0-alpha.4] - 2026-05-18

### Fixed

- **Twig override priority for the `@ContentBlocksKit` namespace.** The bundle no longer manually registers its `templates/` path under its own Twig namespace — this was duplicating Symfony's `AbstractBundle` auto-detection and inserting the vendor path with higher priority than the host app's `templates/bundles/ContentBlocksKitBundle/` override directory, effectively disabling the standard override mechanism. Override directories now work as documented.
