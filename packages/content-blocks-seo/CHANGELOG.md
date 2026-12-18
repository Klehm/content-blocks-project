# Changelog

All notable changes to `klehm/content-blocks-seo` are documented here.

The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and
this package follows [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

## [1.9.1] - 2026-12-18

No change in the SEO package itself. An edit held back by an invalid field
says why, and fast edits on such a block no longer fail
(`klehm/content-blocks`). The five packages are tagged together.

## [1.9.0] - 2026-12-17

No change in the SEO package itself. Link fields that suggest the host's
pages and store a reference, resolved at render, in rich text too and carried
through an export (`klehm/content-blocks`); the kit's link fields and rich-text
link dialogs offer those pages (`klehm/content-blocks-kit`); link fields
shared until a language points elsewhere (`klehm/content-blocks-i18n`). The
five packages are tagged together.

## [1.8.0] - 2026-12-15

No change in the SEO package itself. Dependency tags for the render cache,
`cb_fold` groups in the sidebar, the slider options grouped and
`content_blocks.slider.hidden_options`, a paste without a preview reload
(`klehm/content-blocks`); a gallery of one column, the image *Dimensions* and
video *Playback* popovers (`klehm/content-blocks-kit`). The five packages are
tagged together.

## [1.7.3] - 2026-12-14

No change in the SEO package itself. Continuous scrolling and more slider
settings, a padding or margin set to 0 applied (`klehm/content-blocks`); a
full-width image with a fixed height (`klehm/content-blocks-kit`). The five
packages are tagged together.

## [1.7.2] - 2026-12-14

No change in the SEO package itself. Settings per viewport
(`ResponsiveType`), a carousel inside a block and the anchor link of a tab
(`klehm/content-blocks`); button width per viewport
(`klehm/content-blocks-kit`). The five packages are tagged together.

## [1.7.1] - 2026-12-11

No change in the SEO package itself. The tab bar of sections shown as tabs follows
the first tab's width (`klehm/content-blocks`). The five packages are tagged
together.

## [1.7.0] - 2026-12-10

No change in the SEO package itself. Render cache and published revision
(`klehm/content-blocks`), first-section images (`klehm/content-blocks-kit`).
The five packages are tagged together.

## [1.6.2] - 2026-12-08

No change in the SEO package itself. Settings per viewport
(`klehm/content-blocks`) and custom SVG icons (`klehm/content-blocks-kit`). The
five packages are tagged together.

## [1.6.1] - 2026-12-07

No change in the SEO package itself. The host can name the exported zip
(`klehm/content-blocks`). The five packages are tagged together.

## [1.6.0] - 2026-12-07

First release, numbered with the other packages, which are tagged together.
Requires `klehm/content-blocks` ^1.5; selecting a block from a finding needs
1.6. No migration.

### Added

- **First release: an SEO audit panel in the builder.** It checks the draft
  page, template included, for a missing or second `h1`, a skipped heading
  level, an empty heading, images without alternative text, links with no or
  vague text, and long paragraphs. A finding inside a block selects it (core
  `cb:focus`; on an older core the list still shows, the click does nothing).
  The panel opens from the Actions menu and checks again after each save.
  Configurable: `paragraph_max_words`, `generic_link_texts`,
  `disabled_checks`.
