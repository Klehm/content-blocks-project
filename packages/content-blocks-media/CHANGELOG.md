# Changelog

All notable changes to `klehm/content-blocks-media` are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

## [1.9.1] - 2026-12-18

No change in the media package itself. An edit held back by an invalid field
says why, and fast edits on such a block no longer fail
(`klehm/content-blocks`). The five packages are tagged together.

## [1.9.0] - 2026-12-17

No change in the media package itself. Link fields that suggest the host's
pages and store a reference, resolved at render, in rich text too and carried
through an export (`klehm/content-blocks`); the kit's link fields and rich-text
link dialogs offer those pages (`klehm/content-blocks-kit`); link fields
shared until a language points elsewhere (`klehm/content-blocks-i18n`). The
five packages are tagged together.

## [1.8.0] - 2026-12-15

No change in the media package itself. Dependency tags for the render cache,
`cb_fold` groups in the sidebar, the slider options grouped and
`content_blocks.slider.hidden_options`, a paste without a preview reload
(`klehm/content-blocks`); a gallery of one column, the image *Dimensions* and
video *Playback* popovers (`klehm/content-blocks-kit`). The five packages are
tagged together.

## [1.7.3] - 2026-12-14

No change in the media package itself. Continuous scrolling and more slider
settings, a padding or margin set to 0 applied (`klehm/content-blocks`); a
full-width image with a fixed height (`klehm/content-blocks-kit`). The five
packages are tagged together.

## [1.7.2] - 2026-12-14

No change in the media package itself. Settings per viewport
(`ResponsiveType`), a carousel inside a block and the anchor link of a tab
(`klehm/content-blocks`); button width per viewport
(`klehm/content-blocks-kit`). The five packages are tagged together.

## [1.7.1] - 2026-12-11

No change in the media package itself. The tab bar of sections shown as tabs follows
the first tab's width (`klehm/content-blocks`). The five packages are tagged
together.

## [1.7.0] - 2026-12-10

### Added

- **Library images give their size to the page.** The host's image resolver is
  decorated to add each library file's width and height, so the kit writes
  `width`/`height` on fluid images. One indexed lookup per image and request;
  needs a core whose `ResolvedImage` carries sizes, skipped before.

## [1.6.2] - 2026-12-08

No change in the media package itself. Settings per viewport
(`klehm/content-blocks`) and custom SVG icons (`klehm/content-blocks-kit`). The
five packages are tagged together.

## [1.6.1] - 2026-12-07

No change in the media package itself. The host can name the exported zip
(`klehm/content-blocks`). The five packages are tagged together.

## [1.6.0] - 2026-12-07

First release, numbered with the other packages, which are tagged together.

Requires `klehm/content-blocks` ^1.6 (`MediaLibraryInterface` is new in the
core). **Needs a migration**: the tables `cb_media` and `cb_media_folder`
(`Version20261020120000` in the sandbox), see the
[guide](../../docs/guide/media-library.md#installing-the-library).

### Added

- **The media library.** A `cb_media` row per stored file (path, kind, title,
  alt, MIME type, size, dimensions) and `cb_media_folder` to sort them. The
  host's `FileStorageInterface` is decorated so every upload and every imported
  file gets its row; a failed row is logged and never fails the upload.
- **The library counts as a reference for the asset GC**: a file it holds is
  swept only once it has been removed from the library.
- **`content-blocks-media:import`** takes in the files stored before the
  package: by default the ones some content uses, `--all` for every file,
  `--dry-run` to see what it would add.
- **The picker**, a builder shell fragment answering *Browse library*: the
  files of the field's kind, newest first, with search, folders, upload into
  the current folder and *Insert* (or a double click). It needs no Stimulus
  controller and no asset build: its script and stylesheet are served by the
  package. Routes under `/_content-blocks/media` by default,
  `config/routes/bare.php` to mount them elsewhere.
- **Managing the library from the picker**: create, rename and delete folders
  (a deleted folder hands its files to the root), edit a file's title and alt
  text, move it, see the pages that use it, remove it from the library (the
  file itself stays). Every change needs `MediaManagerInterface`, denied by
  default (`AllowAllMediaManager` lets every editor manage).
- **The picker behaves like a file browser**: drop files from the desktop on
  it to upload them into the folder shown, select several with Ctrl/Cmd- or
  Shift-click (Ctrl/Cmd-A for all), drag them onto a folder or a crumb of the
  trail to move them, remove several at once, and let go of the selection with
  a click on the empty zone, on the selected file, or Escape.
- **Pages load as the grid scrolls**, a page of 40 at a time, with *Show more*
  as the fallback where `IntersectionObserver` is missing.
- **Errors in the editor's language**: every error of the package's endpoints
  carries a translated `message` beside its `code` in `error`; the picker
  shows the message, never the code. A file over the upload limit (the package's,
  or PHP's when lower) is refused before it is sent.
- **Media library in the builder's Actions menu**: the picker opened for no
  field, images and videos together, without *Insert*, to sort, rename and
  upload ahead of time.
- **The picker in the i18n workbench**: it stands alone, so the workbench
  renders it and offers it on media rows (`klehm/content-blocks-i18n` with
  this release).
- **The library's alt text fills the block's** when a file is inserted into an
  empty alt field.
- `content_blocks_media.kinds` (`[image, video]` by default) picks the fields
  that offer *Browse library*.
