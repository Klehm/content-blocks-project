# Rendering — the pipeline and its seams

Integrator-facing version: the *Draft / publié* section of
[../../CLAUDE.md](../../CLAUDE.md), and [../guide/](../guide/) for the extension
points.

## What each mode renders

**PUBLIC** is the last published state and nothing else: only entities carrying
a `publishedAt` (Section, Column) or a `publishedData` (Block), at their
published positions, in their published columns, with their published settings.

**PREVIEW** merges the draft in, keeps soft-deleted entities with a marker,
orders by `previewPosition`, and embeds the overlay bridge so the admin window
can react to clicks inside the iframe.

Mode is auto-detected from the request — `cb_preview=1` *and* `canEdit()` — and
anything else falls through to PUBLIC. The single-block and single-section entry
points skip the heuristic and default to PREVIEW, because only the builder calls
them.

## The deleted flag is draft-only

`deleted` is an intent to remove at the next Publish, not a removal. The
templates prune a flagged subtree whenever they render without the chrome, which
is right for a chromeless preview and would be a leak in PUBLIC — so the
renderer only computes the flag in PREVIEW. This is the single rule that makes
the published render immutable across a whole builder session.

The same asymmetry explains `publishedColumnBuckets()`. A cross-column drag
writes the block's column FK immediately, because that FK *is* the draft
location — the builder, the preview and the Doctrine cascades all walk it.
`publishedColumnId` remembers where the block was published so PUBLIC can keep
showing it there. The method returns `[]` when no block in the area carries one,
which is the overwhelmingly common case; callers then read each column's own
collection, exactly as they did before the column could move.

## The tree is loaded in one query

Sections, columns and blocks are lazy collections, so walking an area cost one
query per section and one per column: 207 for a page of 92 sections, as many
again for the headless JSON, the navigator, or the re-render of one block that
others read. `ContentAreaTreeLoader` fetch-joins the three levels in a single
query before each full walk: the area render (and a section render in PUBLIC,
which needs the published buckets), the data render, the navigator, the
dependents, the unpublished-changes check, the structure captures of the
history, Publish and Discard.

It never overwrites what is in memory. Doctrine fills a fetch-joined collection
only while it is uninitialized, and an entity it already manages keeps its
fields, so the loader can run after a controller changed the draft and before
the flush. It does nothing for an area not yet persisted, or once every
collection is loaded, so a second call costs one walk over arrays.

Nothing is kept between requests: the collections live on the entities, which
the EntityManager clears. `render-query-count.spec.js` pins it, through the
sandbox's `X-E2e-Query-Count` header: a page of eight sections costs what a
page of two does.

## The first section loads its images first

Every image the kit renders was `loading="lazy"`. Below the fold that is right;
in the first section it is the opposite of what the page wants: the browser
holds a lazy image until layout has decided it is visible, so the largest
picture of the viewport (the LCP element, more often than not) starts
downloading last. Lighthouse flags it as `lcp-lazy-loaded`.

The renderer cannot know the fold, but it knows which section comes first, and
a first section is above the fold on any screen. `BlockRenderer` marks it: the
first section the mode renders (a draft-deleted one is skipped in PREVIEW, which
still lists it), and every block inside it gets `BlockView::$aboveFold = true`.
The kit's views read it:

- `image`: `loading="eager"` and `fetchpriority="high"`;
- `gallery`: the first row of the grid (`columns` items), or the first slide;
- `card`: the first row.

Only the first section, never the first N blocks: a hero section with a tall
text column and an image beside it puts the image above the fold whatever its
rank. Over-marking costs little (an eager image is still downloaded once), but
`fetchpriority="high"` loses its meaning if everything carries it, so it stays
on the image block.

**A background image is invisible to the preload scanner.** The section's
background is written into `--cb-s-bg-img`, a CSS custom property: the browser
learns about the file only once the stylesheet has applied it to a laid-out
element. For the first section, the view-model carries `leadImage` (the URL
read back from the decorator's variable) and `content_area.html.twig` prints a
`<link rel="preload" as="image" fetchpriority="high">` before the area. A link
inside `<body>` is valid and honoured; the host's `<head>` is not ours to write.

**Intrinsic size.** `ResolvedImage` has optional `width`/`height`: the file's
size, when the resolver knows it. The image view then writes `width`/`height`
on a fluid image too (`full`, no ratio, no pinned height), so the browser
reserves the box before the bytes arrive (CLS). With a preset width, the height
is scaled from the ratio. A resolver that knows nothing leaves both `null` and
the markup is unchanged. The media library fills them from `cb_media`
([media.md](media.md#a-library-image-knows-its-size)).

## The render cache

`content_blocks.render_cache` decorates `BlockRendererInterface` with
`CachingBlockRenderer`, outermost (priority -1024): a hit skips every other
decorator, the i18n prefetch included. It caches `render()` in PUBLIC only,
for an area published at least once, never the block and section fragments
the builder swaps.

**Why the published revision is the key.** The public render changes at
Publish and nowhere else, which is the immutability rule of this file. So
nothing has to be invalidated for correctness: a Publish is a new key, and the
tag `cb_area_{id}` on a tag-aware pool only frees the old entries. The key also
holds the language, the scheme + host + base path (the asset and image URLs
carry them), the host's `RenderCacheKeyPartInterface` parts, and a token drawn
at each container build: a deploy changes templates and config without a
Publish, and a Redis pool outlives it.

**Holes.** An `UncachedBlockInterface` block is rendered on every request
without giving up the rest of the page. On a miss, the decorator renders with
`RenderContext::withUncachedMarkers()`; `block.html.twig` then wraps the view
of each such block in `<!--cb-uncached:ID-->…<!--/cb-uncached-->`. The page
returned has the markers stripped; the page stored keeps the opening marker in
place of the view. On a hit, the blocks are loaded in one fetch-join query
(their column and section come along, a decorator reaches them) and
`BlockRenderer::renderBlockView()` draws each view through the same
`buildBlockViewModel()` as the full render, so the refilled page is the render
byte for byte. That is what `BlockRendererTest` and `render-cache.spec.js`
compare. The wrapper stays cached: classes, styling and order follow Publish.

**When nothing is stored.** A renderer the host swapped in draws no markers.
The miss counts the uncached blocks the area publishes (`AreaBlocksInterface`)
against the markers it found and does not save on a mismatch: an uncached
block frozen in a cached page would be a silent bug. A hit whose block has
gone (a write outside Publish) renders the page whole.

**Dependency tags.** A block can read what another area or the host owns (a
carousel of pages, a synced catalogue): the revision says nothing of it.
`RenderCacheTags` is a stack of frames: the miss runs the render inside
`collect()`, and `add()` writes to every open frame, so an area rendered
inside another tags the outer page too. Outside a frame (preview, headless,
a hole redrawn on a hit, the cache off) `add()` is a no-op, which is why it is
registered without the cache and gets the pool only with it. An area's own
`cb_area_{id}` is the tag offered for another page: Publish invalidates it
already, so a carousel needs no listener. Tags are checked on `add()`, since
Symfony's reserved characters would otherwise throw from inside the pool's
callback, mid-render. A hit runs no resolver: a side-effecting one (JSON-LD
for the `<head>`) silently does nothing then, said in the guide.

**What it does not see.** A write to published fields outside Publish, and in
development a template edit (the container, hence the token, is not rebuilt).
Hence off by default, and off in the sandbox demo: `CB_RENDER_CACHE`, read at
runtime since an env placeholder only decides per request, is set by the
Playwright web server alone, and `bin/reset.sh` empties the pool because a new
database starts its ids and revisions over.

**Why `enabled` is not a `canBeEnabled()` node.** From Symfony 8.2 that node
resolves an env var at compile time (`resolvesAtCompileTime()`), with the value
the environment has when the container is built. CI compiles it before the web
server exports `CB_RENDER_CACHE=1`, and a fresh container is not rebuilt for an
env change, so the cache stayed off on the Symfony 8 leg alone. The node is
written out by hand with the same shortcuts (`true`, `false`, `~`, an array),
so a placeholder reaches `loadExtension()` as a string again and the decorator
reads it per request. `RenderCacheConfigTest` goes through the real extension
merge to hold it.

## Why chrome is a separate flag from mode

`cb_chrome=0` renders draft content **without the editing chrome** — no
`builder.css`, no add tray, no section handle, no overlay script, soft-deleted
subtrees left out. It is what the page will look like once published, drawn from
unpublished data.

It exists for *readers* of a draft rather than editors of one: a review link, an
approval step, the translation workbench preview pane. There the builder
toolbars would be dead ends, because there is no builder around them.

Absent or any other value keeps the chrome, so every preview URL written before
the flag existed renders exactly as before. Chrome is only ever on in PREVIEW —
public pages have never had it.

## Why the pipeline takes a context object

The render methods used to take a bare `?RenderMode`. Adding a parameter to a
published interface breaks every implementor, so `RenderContext` carries the
inputs instead and can grow without another signature change.

Locale is the first passenger. Content translation lives in a satellite package,
but the seam it plugs into had to be frozen with the 1.0 contract.

Both properties are optional and null means *decide for me*: a null mode is
resolved from the request, a null locale defers to whatever the host considers
current. Setting a locale explicitly renders an area in that language regardless
of the request — a language switcher, a sitemap job, a transactional email.

Inside a resolver the mode is always concrete: the renderer materializes it
before running the pipeline, so branching on PREVIEW versus PUBLIC is safe there.
Materializing lazily also keeps the request-inspecting heuristic off the hot path
of the single-block and single-section entry points.

## Resolving what a block renders

`BlockDataResolverInterface` is the seam for **what** a block renders;
`BlockDecoratorInterface` is the seam for how its wrapper looks, and by contract
cannot touch `data`. Resolvers are autoconfigured, run in tag priority order, and
each receives what the previous one produced — a pipeline, not an accumulator,
because the payload is one value refined in turn.

`CoreBlockDataResolver` seeds it at priority 256: PREVIEW shows the in-flight
edit falling back to the published value, PUBLIC shows only what was published.
Everything registered afterwards transforms a payload rather than producing one.
A host wanting a different seeding rule registers at a higher priority and
ignores the incoming `$data`.

The motivating case is translation — merge the requested locale's field values
over the source payload — but the shape is general: placeholder tokens, computed
values, A/B variants.

Contract for an implementor:

- **return** the payload, do not mutate in place; returning `$data` unchanged is
  a valid no-op;
- stay side-effect free — this runs once per block on every public page render,
  possibly inside a warm cache.

## What a block view receives

A view is included with `with_context = false`, so its variables are its whole
input: `data`, `block_id`, and since 1.5 `block` and `context`. Before them a
view could not tell the builder from the public page, nor which language it was
rendered in, short of reading `app.request`, which says nothing in a console
render and is not what the renderer decided.

- **`block` is a `BlockView`, not the entity.** The entity carries both twins,
  so a view holding it could print a draft on the public page, and walking
  `block.column.section` would lazy-load mid-render. `id` and `type` are what a
  view needs; adding a property later is additive, removing one is not.
- **`context` is the render's own context, with the mode pinned** (the renderer
  materializes it before any view runs, so `context.mode` is never null) and
  **the locale filled from the request** when the caller left it open. Only the
  copy handed to views is filled: the context the resolvers see is unchanged,
  since an i18n resolver treats an open locale as "ask the request" itself.
- **One include, three entry points.** The full render, `renderBlock()` and
  `renderSection()` all reach a view through `render/block.html.twig`, fed by
  `buildBlockViewModel()`, so a hot-swapped block sees the same variables as
  the page it lands in.

A host overriding `render/block.html.twig` keeps its own `include()`, which
does not pass the new variables. That is why the guide tells views to read
`context ?? null` until the override is updated, rather than the package
switching the include to `with_context = true`, which would hand a view every
variable of the wrapper.

## CSS and JS a block declares

`BlockAssetsInterface` is optional, like `BlockPreviewHintInterface`: a block
type that does not implement it adds nothing to the page, so the HTML of a host
that does nothing is byte for byte what it was.

- **Asked per block, with the resolved data.** `buildBlockViewModel()` calls
  `assets($data)` with what the view receives, so the declaration can depend on
  the content (a carousel's script) rather than on the type alone.
- **Collected per page, deduplicated in order.** `render()` walks the tree it
  built and `BlockAssetUrls` merges the lists, so two galleries link one
  script. The content area template emits them after the core's stylesheets.
  `renderBlock()` and `renderSection()` emit none: they are fragments.
- **Paths through `assets.packages`, when there is one.** The core does not
  require `symfony/asset`; the service is injected `nullOnInvalid`, and without
  it a path is linked as written. A leading `/` or a scheme means a URL.
- **The preview's own route for hot-inserted blocks.** A fragment swapped in
  place is not a page render, so nothing would link a type the page did not
  hold before. In PREVIEW each block wrapper carries its list
  (`data-cb-assets`), and the overlay's `ensureAssets()` appends what
  `<head>` lacks after every insert or replace. Elements are created, not
  parsed from HTML, so a script runs; classic ones get `async = false` to keep
  their order. The public markup has no such attribute. Only fragments
  (`renderBlock()`, `renderSection()`) carry the list: see below.
- **Bundler entries through an adapter.** `entries` are resolved by
  `EntrypointResolverInterface`, so the core names no bundler. The shipped
  `EncoreEntrypointResolver` is registered and aliased only when
  WebpackEncoreBundle's interface exists (`interface_exists()` in
  `services.php`), the bundle staying a dev dependency; `BlockAssetUrls`
  takes the interface `nullOnInvalid` and throws if a block declares entries
  with no adapter. A host aliases its own (Vite) and wins. Encore's lookup
  dedupes per request, which is the point (the layout's runtime is not linked
  twice) and the trap: a per-block list built during the full render would
  consume the files before the page-level list asked. Hence the list on the
  wrapper is built for fragments only, which arrive in requests of their own;
  a full render never needs it, its page-level tags having linked everything.

What the experiments showed, against the sandboxes, before these rules:

- *Encore, the entry's file as a plain path*: CSS applied, script loaded, never
  run (no runtime on the page), no error. With `entries`: runtime, shared
  chunk and entry, in order, in the preview and on the page.
- *AssetMapper, a relative import*: 404 on the unversioned file when the
  block module is not an entrypoint, even with `importmap('app')` on the page.
  Declared `entrypoint: true` in `importmap.php` but passed to no
  `importmap()` call, it works: `importmap()` maps the imports of every
  declared entrypoint and runs only those it is given, so the module resolves
  its imports and is fetched nowhere else (compiled and dev server alike). A
  CSS import from it is linked too, by AssetMapper's own shim, but only after
  the script runs, hence `stylesheets` for the block's CSS. No AssetMapper
  adapter: a module is one file, which `asset()` already resolves.

## Replacing the renderer itself

`BlockRendererInterface` is aliased to the shipped `BlockRenderer`; a host that
needs to wrap output, swap the mode heuristic or add caching re-aliases it,
typically decorating the default with `#[AsDecorator]`.

Prefer a data resolver when the goal is to change what a block renders rather
than how the tree is walked — a far smaller surface to own.

`renderBlock()` and `renderSection()` exist for the builder hot-swap path. Both
reuse the same Twig wrapper the full area render uses, so a hot-swapped fragment
is byte-for-byte identical to its in-page form: the block keeps its
`data-cb-block-id` marker, decorators and view template. The section case only
copies the wrapper attributes back, leaving the inner blocks and their JS state
untouched.

## The data render

`ContentAreaNormalizer` is the HTML renderer without Twig, and the point of its
design is that it cannot disagree with the HTML render about **what is on the
page**. Both read `RenderTree` (`@internal`): which sections, columns and blocks a
mode shows, in which order, in which column (`publishedColumnBuckets`), with
which settings (preset underneath, defaults stripped) and which ranks per
viewport. Before it existed these rules were private methods of `BlockRenderer`.
A second copy for the JSON would have been a second place for the RC3 leaks to
come back, and the JSON would have broken first, because nothing looks at it
the way an editor looks at a page. `PublishedRenderImmutabilityTest` and the e2e
immutability spec both snapshot the public JSON next to the public HTML for the
same reason.

What it deliberately does not share:

- **Decorators.** They produce classes, inline styles and attributes, which is
  markup. The JSON carries the values they were derived from (`settings`,
  `data.styling`), and the client decides how to draw them.
- **The fragment defaults.** `renderBlock()` / `renderSection()` default to
  PREVIEW because only the builder calls them. `normalizeBlock()` /
  `normalizeSection()` are called by host code serving visitors, so a missing
  mode goes through `resolveMode()` like a whole area does. A PREVIEW default
  here would leak drafts to the first host that forgot the context.
- **Soft-deleted nodes in PREVIEW.** They are left out, as with `cb_chrome=0`:
  a client has no strike-through to show them with.

`normalizeBlock()` walks the whole area's entity tree to find its block, and
resolves data for that block only. Finding a block's siblings in PUBLIC
depends on `published_column_id`, so the lookup goes through the same walk
instead of `$block->getColumn()`, which is the draft column.

**Block normalizers, not a method on the block type.** The cleanup a view
does (image resolver, HTML sanitizer, safe links) needs services. Kit block
types are built from config arrays, so they cannot take services, and a host
may want to normalize a kit block differently. A tagged pipeline, shaped like
`BlockDataResolverInterface`, allows both. The kit registers it behind
`interface_exists()`, as the i18n package did for the 1.5 seams, so the kit's
core floor does not move.

**`toJson()` is on the interface** because PHP cannot tell an empty map from an
empty list. `settings` and `data` are cast to objects there, and only there, so
`normalize()` keeps plain arrays for PHP and Twig callers.

**No route.** An area id tells nothing about whether its owner is public, so a
package route would be either an IDOR or a second `AccessCheckerInterface`
with the opposite meaning. The sandbox shows the five lines a host writes.

## Section decorators emit variables

`SectionDecoratorInterface` contributes classes, attributes and inline styles for
a section's outer markup. Decorations merge in service order, the built-in one
first, so a host extension can react to or override its output.

`StylingSectionDecorator` deliberately emits CSS custom properties that the
package stylesheet maps to real declarations, rather than writing the
declarations itself. Inline style cannot carry a media query, so the indirection
— decorator emits vars, stylesheet emits responsive rules — is the only clean
path to per-viewport section styling.

Section variables are namespaced `--cb-s-*` so they do not inherit into
descendant blocks, which read `--cb-b-*`.

Spacing variables (padding, margin, gap) go through `ViewportVars`, which drops
a value repeated from the viewport above: mobile falls back to tablet, tablet
to desktop. **The first value set on a side is always written, `0` included**:
past desktop the chain does not end on `0` everywhere. A section's left and
right padding fall back on the gutter (`--cb-s-gutter`), so an unwritten `0`
used to render as the gutter, and the gap's default is `1rem`. A tablet `0`
under a desktop `40` is written too. An all-zero box also earns `--styled`,
the class that zeroes the host's or kit's own spacing. The elision leans on
nothing inheriting these variables from an ancestor, which holds as long as
blocks do not nest styled blocks.

The centered width mode is the same trick for a different reason: `--cb-row-max-w`
constrains the inner `.cb-row`, not the `<section>`, so the section background
still spans the viewport while its content stays capped. The decorator only has a
handle on the section element, so emitting a variable is how it reaches the row.
A missing key falls back to the configured default, so a centered section is
never accidentally uncapped; an explicit `0` is preserved and means *no cap*.

The default is bound to `content_blocks.section.default_max_width` and shared
with `CoreSectionDefaults`, so the form pre-fill and the rendered output read the
same number and move in lock-step when a host overrides the parameter.

### The settings shape

Under `$settings['styling']`:

- `padding`, `margin` — `{desktop, tablet, mobile}`, each
  `{top, right, bottom, left: int, linked: bool}`
- `gap` — the same three viewports, one px value each, set on the section and
  inherited by `.cb-row`
- `backgroundColor` — `#hex`
- `minHeight` — `{value: int, unit: 'px'|'vh'}`
- `verticalAlign` — `start | center | end`

Each responsive family falls back desktop → tablet → mobile in `styling.css`.

## Defaults and why they are stripped

Defaults are merged on form **load**, so widgets with no empty state — an HTML5
color or range input — open on a sensible value rather than a browser fallback
like `#000000`. Providers are autoconfigured and later ones win on conflict.

They are then stripped on the way **out**: `withoutDefaults()` removes
default-equal entries recursively, and drops a nested array that became empty, so
a section saved with a framework default gets no inline style for it. Only real
overrides reach the markup. Decoration sees the trimmed payload; the block type's
own view template still receives the untrimmed `$data`.

`backgroundColor` defaults to `''`, meaning no background. `PaletteColorType` has
a real *None* state, so — unlike the raw `<input type="color">` it replaced — an
untouched form no longer needs a sacrificial `#ffffff` to avoid persisting black.
**Upgrade note**: settings saved before that change may carry
`styling.backgroundColor = '#ffffff'`, which used to be stripped as default-equal
and now renders as an actual white background.

## Column presets are spans

`Column.preset` is `col-N`, a span on a 12-unit grid, and `layout.css` turns it
into `flex-grow: N` over a zero basis. The first version gave each preset a
`flex-basis` computed for its one known row: `col-4` meant a third of the row
minus two gaps. That breaks as soon as layouts are host config. `[4, 8]` mixes
two presets whose bases were each computed for a different row, and `col-3`
had no rule at all. With grow over a zero basis, the browser shares out the
row's real gap and any mix of spans keeps its ratio.

`col-12` keeps `flex-basis: 100%`, so a lone full-width column still wraps
whatever follows it.

Breakpoints only set `flex-basis`, never `flex-grow`, so the column-width
weights (`.cb-col--weighted`) keep their ratio inside a row. At tablet width,
`col-6` goes to half-width only in a row that also holds narrower spans
(`:has()`). Otherwise a weighted two-column row would fall back to 50/50,
which it did not do before.

## Columns and tabs

A section's columns are no longer fixed by its layout. The section sidebar adds,
names and removes them (`ColumnsController`), and the `display` section setting
shows them side by side (`grid`), one at a time (`tabs`) or as collapsible
panels (`accordion`). The layout name
stays what the section was created from, and nothing renders from it but a CSS
class.

**Every mutable column field has a draft twin**, like the rest of the model.
`preset` is the draft and `published_preset` what the page renders, because
adding a column re-spans the others (three `col-6` become `col-4`), and writing
that to a field the public render reads would move the live page before
Publish. `draft_settings` / `published_settings` hold the name. A column
published before the twin existed has no `published_preset`: the render falls
back to `preset`, and `setPreset()` pins the old value on the first change, so
an un-backfilled database is safe too.

**Adding or removing resets the spans to equal.** An uneven `[4, 8]` becomes
`[4, 4, 4]` with a third column. Guessing how to split a custom layout is worse
than a visible reset, and undo restores the presets, which the structure
snapshot records. A delete is the draft flag, blocks included: the column
leaves the builder, stays on the public page until Publish, and comes back
with Discard or undo. The last live column cannot be deleted, and a section
holds at most `ColumnsController::MAX_COLUMNS` (20).

**Tabs are CSS only, with no script on the public page.** The section renders
one radio per column, then a nav of `<label>`s, then the row, as siblings, so
`radio:nth-of-type(n):checked ~ .cb-row > .cb-col:nth-of-type(n)` opens a panel
and `~ .cb-tabs__nav > :nth-child(n)` marks its tab. Those rules are written
out to 20, the column cap. Being a sibling of the row, the nav needs the row's
sizing too: the centered cap (`--cb-row-max-w`) and a fixed full width, since a
vertical alignment makes the section a flex column where it could shrink. A radio group also gives arrow-key navigation for
free. Ids derive from the section id rather than a random suffix, because the
public render must be byte-stable (see the immutability test).

**The accordion is CSS only too, and needs no rule per index.** Each column
is preceded, inside the row, by a checkbox and its header `<label>`, so
`toggle:checked + .cb-accordion__header + .cb-col` opens that panel whatever
the count. Checkboxes rather than radios: panels open independently, and a
radio could never be closed again. The row turns `display: block` so the
section's column gap does not open between a header and its panel. The
interleaving is safe because everything that walks columns selects
`[data-cb-column-id]`, never the row's children by position.

**One panel at a time uses radios, and a radio cannot be unchecked.** So the
row starts with a hidden "none" radio of the same group, and each panel gets a
second header labelled for it. `radio:checked + header` hides the opening label
and shows its twin, so clicking the open header checks "none" and the panel
closes. The builder overlay skips `.cb-accordion__none` when it lines inputs up
with columns. The open index is compared with `is same as`: Twig's `0 == null`
is true, which checked the first panel of every section meant to start closed.

In the builder the same markup is live, and three things keep it usable:

- A **deleted column keeps its place** in the DOM (hidden), so indices still
  line up; the first *live* tab is the one opened.
- A **full preview reload would reopen the first tab**, so the overlay stores
  the open columns per section in `sessionStorage` (a list, for the
  accordion) and restores them on load.
- **Focusing a block opens its tab or panel** (`revealTab`). The tree panel and the
  sidebar can select a block that sits in a closed tab.

A tab title renders through `ColumnSettingsResolverInterface` (autoconfigured,
empty by default), which is how the i18n package puts it in the page's locale.
See [i18n.md](i18n.md#tab-titles-are-translated-beside-the-column).

`patchSection` swaps the radios and the nav, or re-inserts each toggle and
header before its column, along with the classes. It keeps what was open when
those columns are still there, so switching an accordion to tabs keeps the open
panel as the open tab, and a rename or a display toggle updates in place. Adding or removing a column changes the row itself, so it
reloads the preview and remounts the sidebar.

## Column styling

A column can have its own padding, background (colour, image, veil), rounded
corners and vertical alignment. Spacing and colour used to stop at the section,
so a coloured "card" next to a plain column meant a custom block.

**Stored beside the label, under `styling`**, in the column's
`draft_settings`, so the publish twin, Discard, undo, cloning, the clipboard,
templates and import all carry it with no new column or migration.
`ColumnSettings::sanitize()` is the gate, since those payloads come from
outside: known keys only (`ColumnSettings::STYLING_KEYS`), scalars or the
spacing box's arrays, everything else dropped. `borderRadius` is a
`ResponsiveBoxSpacingType` with `corners: true` (corner labels, `max` 200),
each viewport stored `{top, right, bottom, left}` in `border-radius` order like
the kit's image. The decorator resolves the inheritance per corner itself and
writes one shorthand per viewport (`--cb-c-radius`, `-t`, `-m`), a repeat left
out: per-corner variables would be twelve fallback chains for a value that
rarely changes. A bare number or one set of corners, the shapes it had earlier
on this branch, reads as the desktop value. The decorator re-checks every
value at render time, as the section one does.

**Edited from the section sidebar, not by selecting a column.** A column is not
a selection target in the preview: making it one would mean a new sidebar kind,
a click arbitration with the blocks inside it, a clipboard scope and a tree
node that edits. The section sidebar gets a *Columns style* tab with one panel
per live column. The fields belong to the section form (`columnStyles`, keyed
`c{id}`), so a change goes through the section's own save: one request, one
undo step covering the section and its columns
(`JournalScope::sectionAndColumns()`), and the section's preview markup comes
back with it, which matters for the next point. `SectionSidebarController`
strips `columnStyles` from the section's settings and writes each column's.
The tab follows the section's styling switch (`styling.section`) and
`structure.columns`.

**Padding cannot sit on `.cb-col`.** Columns are `flex: N 1 0` (see
[Column presets are spans](#column-presets-are-spans)): with a zero basis, a
column's padding is added on top of its share of the row, so a `col-6` with
40px each side ends 80px wider than its `col-6` neighbour. A styled column
therefore renders its blocks inside a `.cb-col__inner` wrapper, which carries
the padding, background, radius and veil, and fills the column's height (it
is a flex child of a flex column).

**Only a styled column gets the wrapper.** An unstyled one is byte for byte
what it was, so a host selector like `.cb-col > .cb-block` keeps working on
every page that does not use the feature, and both immutability nets stay put.
The cost is two shapes of column, and it falls on code that walks into one:

- CSS: the inner is a flex column too (so a block's `alignSelf` still
  works), and the order-per-viewport rule covers `.cb-col__inner > .cb-block`.
- The overlay puts a block into `blockContainer(column)` (the inner when there
  is one) when it inserts or moves one into a column.
- `patchSection` adds or removes the wrapper around the column's existing
  children when a save styles or un-styles a column, rather than reloading.

The variables are set on `.cb-col` (`--cb-c-*`, namespaced so blocks never
inherit them) and read by the inner; the classes `cb-col--styled`,
`cb-col--bg-image` and the tone `cb-col--bg-dark|light` go on `.cb-col` too,
so a host targets the column it already knows.

**The image is resolved at the column's width.** The background-image logic
(resolver, `url("…")` escaping, scheme check, size/position whitelists, veil,
tone from a veil of 40% or more) moved out of `StylingSectionDecorator` into
`BackgroundImage`, shared by both decorators. A section asks the resolver for
1920px; a column asks for its span's share of that, never under 800px, since
a column stacks to the full width on a phone.

**A column's image is an asset like any other.** `ContentAreaAssetReferenceProvider`
reads column settings, so `assets:gc` keeps the file; the exporter tokenizes
column settings like section ones, and the import rewrites them. Before this,
column settings only held a label, and neither had a reason to look.

## Section tabs

*Spike — the rules below are what the prototype does, not settled design.*

Columns shown as tabs (above) cover a tab whose content fits in one column. A
tab that needs its own columns, background or spacing is a whole **section**:
`tab: true` in a section's settings (`SectionTabs`), with `tabTitle`,
`tabSubtitle`, `tabIcon`. Consecutive tab sections make one group;
`tabNewGroup` splits two adjacent groups.

- **Grouping is read at render time, never written.** `SectionTabs::group()`
  walks the rendered sections in their mode's order (draft in the preview,
  published in public), so a move, delete or insert never rewrites a setting,
  the journal holds nothing extra, and the published render follows from the
  published settings alone. A deleted section neither starts nor ends a group,
  so the preview groups exactly as the page will once it is published.
- **Markup**: `render/section_tabs.html.twig` wraps the group: one radio per
  section, the nav (`label for`), then `.cb-section-tabs__panels` holding a
  header label before each `<section>`. CSS-only, rules written out to
  `MAX_TABS` = 20 like the column tabs. Below 540px the nav hides and the
  headers show: the group reads as an accordion. The section keeps its anchor
  as its `id`; `data-cb-tab-panel` names its radio, which `panels.js` checks
  when the URL fragment points inside a closed tab.
- **Sections are no longer all children of `.cb-content-area`.** Anything
  walking sections must select `[data-cb-section-id]`, not `:scope >`. The
  overlay reloads the preview for every in-place section move, delete and
  duplicate while a group is on the page (groups merge and split), treats a
  group as one drop unit, and opens a section's tab when it is focused.
- **Builder**: a click on a tab selects its section; `+ Tab` creates a section
  right after the group's last live tab (`tabAfter` on the create endpoint).
  *Turn into tabs* (section toolbar, `POST /section/{id}/tabs`) makes the
  section a first tab and adds a second, one undo step
  (`JournalScope::structureAndSettings()`); it sets `tabNewGroup` on itself
  after a group and on the group below, so neither merges. A hot section patch
  relabels the tab in place, and reloads when `tab`, `tabNewGroup`, the icon
  or the style change, or always when a host template draws the tab.
- **Styles** live on the group's first tab (`tabStyle`): one owner, no write
  to the other sections. The sidebar finds the group in draft order
  (`SectionTabs::groupOf()`): the first tab gets the select, the others a
  hidden unmapped field of the same name, so `cb-condition` gates the
  style-dependent fields alike on every tab. Integrator API:
  [docs/guide/section-tabs.md](../guide/section-tabs.md).
- **Width**: the group is as wide as its first live tab's row. A tab's
  sections each have their own `widthMode`/`maxWidth`, but the nav is one bar
  above all of them, so one of them has to decide, and the first tab already
  owns the style. `SectionWidth::maxWidth()` is the rule, shared with
  `BuiltInSectionDecorator` (`centered`, then `maxWidth`, the configured
  default when the key is missing, `0` or a non-integer for no cap);
  `BlockRenderer` puts it on each section's view model as `maxWidth` and on
  the group as `group.maxWidth`. The template writes it as
  `style="--cb-tabs-max-w: <n>px"` on `.cb-section-tabs`, and **only then**:
  a group with no cap renders byte for byte as in 1.7.0. `layout.css` gives
  `.cb-section-tabs__nav` `max-width: var(--cb-tabs-max-w, none)`,
  `margin-inline: auto` and `box-sizing: border-box`, the box model of
  `.cb-row`, which has no padding of its own: when both fit, the nav's edges
  are the row's. The nav keeps no element of its own around it, so
  `.cb-section-tabs` stays a direct child of the area (the overlay selects
  `:scope > .cb-section-tabs [data-cb-section-id]`).
  **`--cb-tabs-max-w` is public**: a theme may set it (on `:root`, or on
  `.cb-section-tabs` for a group without a cap of its own; the inline value
  wins where there is one). A theme that pads its sections, so that the row
  is narrower than the group on a small screen, pads the nav the same way
  (`padding-inline` with `box-sizing: content-box`). The pills and cards
  styles only restyle the tabs inside the capped nav; on a phone the nav
  holds no tab (the headers sit in the panels, uncapped as before). In the
  builder, `patchSection` copies the first live tab's `--cb-row-max-w` onto
  the group after a save (or removes it), so the preview follows without a
  reload; a delete, move or restore already reloads it.
- **Copies** join the group they land next to: duplicate, paste and a
  section template drop the copy's `tabNewGroup`
  (`SectionTabs::joinNeighbours()`), which would otherwise split the group
  when the first tab is duplicated. Import and *Insert content* restore a
  whole area and keep it, since the groups they carry are already right.
- **Headless** stays flat (`format: 1`); each section adds `tab` and
  `tabGroup` (its group's first section id, by `SectionTabs::group()`), so a
  client never reimplements the rule.
- **Nesting**: a tab may show its own columns as tabs, a slider or an
  accordion on desktop and tablet; the CSS holds, since each set of radios
  only reaches its own siblings. Not on a phone, where the group already is
  an accordion: an accordion of tabs inside one is a maze, and `#anchor-N`
  would name two panels. `SectionDisplay::resolve()` reads `tab` and clamps
  the mobile display with its own table (`IN_TAB_GROUP_MOBILE`: tabs or an
  accordion above → `grid`, a slider stays allowed). It is the only place
  a narrower viewport gets *less* compact, so `layout.css` carries the one
  undo block, `.cb-section--responsive.cb-section--m-grid` at ≤ 540px. The
  sidebar mirrors the table, re-clamping when `tab` is ticked. The column
  titles stay as headings there: a `<p class="cb-col-title">` before each
  column (a `<p>`, since the panel rules count columns with `:nth-of-type`),
  hidden everywhere but on that phone; `patchSection` moves them like the
  accordion headers. A section
  leaving its group keeps the stored `grid`, which the usual rule refuses
  below tabs: it nests again on a phone, with no write.

## Display per viewport

`display` is the desktop value. `displayTablet` and `displayMobile` are
optional, and a missing one inherits the viewport above it. They are flat keys
rather than a `{desktop, tablet, mobile}` map so that every section, preset and
layout written before them stays valid as it is.

**A narrower viewport may only become more compact.** `SectionDisplay::resolve()`
applies the rule, and a value it refuses falls back to the viewport above
rather than failing:

| Above | Allowed below |
|---|---|
| grid, slider | grid, slider, accordion |
| tabs | tabs, accordion |
| accordion | accordion |

The rule exists for the markup, not for taste. Grid and slider are the same
HTML, and so cost nothing to swap. Tabs put their radios and nav *beside* the
row, so tabs below a grid would ship both structures to every visitor. Tabs
turning into an accordion reuse the tab radios: the row only gains one
`<label for>` header per column, and panel visibility is the tabs rule
unchanged — hence one panel always open there, whatever `accordionSingle` says.
Grid or slider turning into an accordion ship the accordion toggles and
headers, hidden until their range.

**Classes.** A uniform section keeps its old markup byte for byte:
`cb-section--display-{d}`. A section that changes gets
`cb-section--responsive` plus `cb-section--t-{t}` and `cb-section--m-{m}`, both
always, resolved. `layout.css` then scopes each mode to a range:

- slider: `display-slider:not(.responsive)` everywhere; otherwise
  `responsive.display-slider` above 768px, `t-slider` from 541 to 768px,
  `m-slider` up to 540px. Disjoint ranges, so nothing has to be undone.
- accordion: sticky downwards, so `display-accordion` everywhere,
  `t-accordion` up to 768px, `m-accordion` up to 540px.
- tabs: unconditional; an accordion range hides the nav.

Accordion toggles and headers are `display: none` outside an accordion range,
which also keeps an invisible checkbox out of the tab order. The tab panels
match `.cb-col:nth-of-type(n)` rather than `:nth-child(n)`, because the
accordion headers interleaved in the row are labels, not divs.

**A column is a region everywhere** once an accordion appears at any viewport,
since its `aria-labelledby` must point at a header that exists. Harmless on
desktop, where the region is merely named.

## The slider

A slide is a column, like a tab or a panel, so a slide holds any blocks. The
row scrolls with `scroll-snap`; `--cb-slides-d/t/m` (1 to 6) set how many
columns show, and the width reuses the row gap. **Swiping needs no script.**

`sliderControls` (`both`, `arrows`, `dots`, `none`), `sliderAutoplay` (seconds,
0 is off) and `sliderLoop` travel in `data-cb-slider` with translated labels.
`assets/slider.js` builds the controls, and is linked by the area template only
when a section needs it — always in the builder, where a display can change
under the editor. A module script runs once per URL, so two areas on a page
still load it once.

The script never decides whether a section is a slider: CSS does, and it reads
the answer back (`scroll-snap-type` on the row). The breakpoints therefore live
in one file. A `ResizeObserver` catches a range change; a `MutationObserver`
catches a section inserted or patched by the builder. Autoplay rewinds at the
end, pauses on hover, focus and a hidden tab, and is off under
`prefers-reduced-motion` and in the builder preview. Loop means the arrows
rewind; an infinite loop would clone slides.

### Continuous scrolling

`sliderContinuous` + `sliderSpeed` (a block: `continuous` + `speed`) put
`continuous: <px per second>` in the config, **only when on**, so a slider
without it keeps the bytes it had. It replaces autoplay (the sidebar hides one
behind the other). The script writes `scrollLeft` from a `requestAnimationFrame`
loop, time-based, so a slow frame does not slow the glide. Three choices:

- **Snapping is turned off on the slides, not on the row** (inline
  `scroll-snap-align: none`). A programmatic scroll under `mandatory` snaps
  back to a card on every frame, and the row's `scroll-snap-type` is what the
  script reads to know it is a slider at all: removing it there would switch
  the slider off. Back on whenever the glide is off (reduced motion, builder,
  a range where it is not a slider).
- **A hand wins, then the glide comes back.** `pointerdown` and `wheel` on the
  row, an arrow, a dot, or any scroll the loop did not write (it compares
  `scrollLeft` with what it wrote) hold it 1.5 s. Hover slows it to 25 %;
  keyboard focus stops it (`:focus-visible`, since a mouse click focuses the
  arrow it hits). Off screen (`IntersectionObserver`) or in a hidden tab, no
  frame runs.
- **No infinite loop.** At the end it rests 1.5 s, scrolls smoothly back to 0,
  waits until it is really there (or jumps after 3 s), rests, and starts again.
  An infinite loop would clone slides, with their ids and focusable content.

The arrows go to the next card *in their direction* (the first stop past
`scrollLeft`), not the nearest one plus one: between two cards the nearest
can be the next. Pinned by `slider-continuous.spec.js`.

### The other options

`SliderConfig::build()` is the one reader for a section's `slider*` settings
and a block's `SliderOptionsType` data, and it **leaves out an option at its
default**, so a slider that sets none keeps its `data-cb-slider` byte for byte.
The `pause`/`play` labels travel only with a slider that moves, `counter` only
with the counter, for the same reason.

- **Pause button**: on by default where anything moves on its own; a
  `hidePause` switch rather than a `pauseButton` one, because a checkbox
  missing from stored settings reads `false`, and a default-on box would turn
  off the day an editor saves any other field. Hidden whenever nothing moves
  (builder, reduced motion), so it never pauses nothing.
- **Page step**: slides per view measured from the slides' pitch, not read
  from the settings: the CSS resolves per viewport and the glimpse changes it.
- **Drag**: mouse only (`pointerType`), a finger already scrolls natively.
  Same snapping trick as the glide; on release it settles on the nearest
  stop, and the click a drag ends in is swallowed (a link under it).
- **Centering**: half the glimpse as a margin on the first and last slide plus
  `scroll-padding-inline`, so the stops the script reads still hold. Padding
  on the row would shrink the `100%` the slide widths are computed from.
  Sections need the glimpse for it (`cb-section--slider-center` comes with
  `cb-section--slider-peek` only); a block's peek is always there.
- **Gap**: blocks only (`--cb-slider-gap-d/t/m`); a section already has its
  column gap, which the slider maths read as `--cb-slide-gap`.

Pinned by `slider-options.spec.js`.

### A glimpse of the next slide

`sliderPeek` adds `cb-section--slider-peek`, which sets `--cb-slide-peek-w` on
the row: the sliver plus one gap. Every slide-width rule subtracts it with a
`0px` fallback, so a slider without it computes the very width it did before,
and nothing in the script changes: its stops are the slides' offsets, clamped to
the scroll end.

The editor's size is `--cb-slide-peek-size`, not `--cb-slide-peek`. A host may
set the latter on the row, and a declaration there beats a value inherited from
the section's `style`. The row rule reads the editor's variable first.

### A block's slider

A block carousel is a host of its own: any `[data-cb-slider]` element whose
direct child is `.cb-slider__track`, every child of the track a slide. One
script for both kinds, so the controls, the ARIA and the autoplay rules cannot
drift; `trackOf()` is the only place that tells a section from a block. The
script keeps a `Set` of hosts beside its `WeakMap`, since a block replaced by a
hot reload is no longer in the document to be found: whatever the last scan did
not see is destroyed, listeners and observer with it.

The CSS keeps the section's rule of disjoint ranges. The view resolves
inheritance (`cb_slider()` → `Responsive`), so each range reads one class
(`cb-slider-{d,t,m}-on`) and one set of variables, and a range that is off
gets no rule at all: the block's own layout stays in charge there. The peek is
a share of the track, its gap included, unlike the section's sliver plus one
gap, because a block has no on/off switch for it: `0%` must be no peek at all.

The script is linked through `BlockAssets::SLIDER` (`content-blocks:slider`),
which `BlockAssetUrls` turns into the versioned route `cb_asset_path()` gives.
A block cannot generate that URL itself: `assets()` has no router.

## Columns per row

`SectionDisplay::columnsPerRow()` lists the viewports that have a value **and**
show a plain grid. Nothing is inherited: the presets already fold a wide grid
on a narrow screen, so a blank viewport keeps that. It stops at the first
viewport with tabs or an accordion: a tab of a section group stacks them on a
phone as a grid, with a full-width title before each column.

The CSS uses disjoint ranges, like the slider, and its `--cb-slide-gap`, which
already holds the gap of each viewport. `:not(:only-child)` lets a lone column
fill its row: the field is only offered from two columns up, so an editor who
removed the others could not clear the value. The builder keeps columns pending
deletion in the DOM, hence the matching rule in `builder.css`.

## Visibility per viewport

`ViewportVisibility` is the one definition. Both values live outside `styling`:
a section drops that subtree when *Customize the style* is off, and
`content_blocks.styling: false` hides its fields.

A block's key is `_hiddenOn`. A plain `hiddenOn` could be a host block's own
field. It is the only reserved key with a form field, hence three exceptions:
the paste replay carries it, the content schema offers it (`blockHiddenOn`),
and what is sent to a language model keeps it. Otherwise an AI revision would
show a block its editor had hidden. `BlockFormType` drops an empty list, so a
block visible everywhere stores what it did before the field.

The hiding rules skip an area with `data-cb-sections`, the attribute only the
builder chrome writes. `data-cb-preview` would be wrong: it is also there with
`cb_chrome=0`, where the workbench must show what visitors see. The classes are
in the markup in every mode, so a hot-swapped fragment needs nothing more.

A section shown as a tab ignores the setting: hiding the panel would leave its
tab, and the open tab could be the hidden one.

## Section anchors

The anchor is a setting, not a column: it is part of the draft/published pair
like every other, so a new anchor reaches the public page on Publish only.
`SectionAnchor` is its one definition, read by the form (clean, then refuse),
the decorator and the headless tree (both re-check, as an import, a preset or a
template writes settings without the form). It is checked in a listener, not a
`Constraint`: the section form must build from a bare form factory, which has
no validator.

The render, not the save, keeps ids unique. Refusing a duplicate on save would
have held every other field of a duplicated section, and a paste or an import
writes no form at all. So the area render walks its sections in page order and
drops an `id` already given, or one on a section pending deletion. A section
rendered alone (a hot reload in the builder) is not deduplicated; that is the
preview, where nothing follows a fragment. The builder's `patchSection` copies
the `id`, or a changed anchor would only show after a reload.

## Opening a tab from the URL

Tabs and the accordion are CSS only, so nothing reads the URL. `panels.js`
does, and only that: on load and on `hashchange` it finds the panel the
fragment names, checks its radio or checkbox (`{panel id}` minus `-panel`) and
scrolls to the target, which the browser could not do while it was hidden.
`#anchor-N` counts the live panels of the section from 1; an element whose
own id matches comes first, so the rule never hides a real id. The builder's
preview does not link it: it has no URL an editor follows.

Inside a group of section tabs the two levels never share a name: a section's
own anchor opens its tab, `#anchor-N` the Nth column panel *of that section*,
and anything inside opens both, the section tab first. Stopping after the
section tab, as the first version did, left `#pricing-2` on the wrong column.

A click writes the fragment back: `change` on a checked toggle of an anchored
section becomes `#anchor-N` (or `#anchor` for a section tab, found through
`data-cb-tab-panel`). `history.replaceState`, not `pushState` nor
`location.hash`: one entry per click would make Back walk through tabs, and a
`hashchange` would scroll. The toggles `openFromHash()` checks itself are
skipped (a flag while it runs), or `#deep` would turn into `#pricing-2`.
The builder's link under the Anchor field is the shell's `data-cb-public-url`
plus the anchor, cleaned in JS as `SectionAnchor::clean()` cleans it.

## The section gutter

`section.gutter` is off by default because a default padding in `layout.css`
would move every existing site. The area carries the value as
`--cb-gutter-default`, the host's `--cb-section-gutter` wins over it, and the
result is `--cb-s-gutter` on each section. An unstyled section takes it as
`padding-inline`; a styled one (`cb-section--styled`, which writes all four
sides) takes it as the fallback of its left and right padding, so an explicit
side still wins. The gated rule (`.cb-content-area--gutter > .cb-section`) is
what keeps a host's own `.cb-section` padding untouched when it is unset.

## Order per viewport

Sections and blocks can be reordered for tablet and mobile. Columns cannot
yet: the preview has no column drag at all. `reverseOnMobile` still covers the
usual case, and applies only where mobile resolves to a grid.

**Each element stores its own rank**: `_order: {tablet?, mobile?}` in a
section's settings or a block's data (`_` is the reserved prefix). A list of ids
on the parent was the alternative. Every copy path — clipboard, template,
import, duplicate — would have had to rewrite those ids, and sections would
have needed settings on `ContentArea`.

**The renderer turns ranks into a full sequence** (`ViewportOrder`), because a
rank alone cannot place a sibling that has none. Ranked siblings sort by rank,
then desktop order; each unranked one is inserted right after its desktop
predecessor. So a duplicate lands after its source, a pasted block after its
anchor, a new block after the last one, with nothing to rewrite on creation.
Mobile builds on the tablet sequence when tablet has one. The result is
`--cb-order-t` / `--cb-order-m` on every sibling of a group that has a rank,
and nothing on the others.

`layout.css` applies `order` to `.cb-content-area > .cb-section` and
`.cb-col > .cb-block` in the two ranges. The area only becomes a flex column
(`cb-content-area--ordered`) when a section carries a rank, because a flex
parent stops vertical margins collapsing and every other page must keep its
spacing. The accordion's open panel is a flex column like a tab panel, so block
order holds there too.

**In the builder the viewport decides what a drag means**, read by the overlay
through `matchMedia`, not from the topbar button. On desktop a drag moves the
element; on tablet or mobile it posts the new visual sequence to
`POST /area/{id}/viewport-order` and nothing moves in the DOM. A block leaving
its column is refused there: CSS cannot express it. A block moved to another
column on desktop loses its ranks. Any hot insert or move in a group that
carries ranks reloads the preview, since the sequence of its siblings changed.

The history field is `order`, read and written inside `settings` or `data`, so
an undo carries the ranks alone and never a whole payload.

## Style presets as a base layer

A `SectionStyle` carries a `cssClass`, a `settings` map, or both — a class-only
preset (pure CSS) and a settings-only preset (pure values) are equally valid.

The settings apply *underneath* the section's own: the preset is the base and the
user's explicit values win key by key. With *Customize styling* off, the saved
settings hold no `styling` subtree at all, so the preset applies untouched.

Presets merge by `name` across providers, later ones winning, and reach the
registry through a tagged iterator so host and package providers surface
together.

## Cloning a section

`SectionClonerInterface` backs both the section duplicate flow and the area-level
replace-content flow. The returned copy is:

- **unattached** — no ContentArea, no `previewPosition` of its own (columns and
  blocks keep theirs); the caller decides where it goes;
- **born as a draft** — every mutable value lands in the draft slots, so the copy
  shows up as an unpublished change like any other edit;
- **draft-wins** — where the source has an in-flight edit, the copy carries it
  rather than the last published value, because the in-flight edit is the better
  evidence of intent;
- **pruned** — soft-deleted descendants are skipped.

Nothing is persisted or flushed; that is the caller's call.

### Why the clone notification is an observer

`SectionCloner` copies a block's `data` wholesale, so anything stored *inside*
`Block.data` rides along for free. Anything stored **beside** a block — a
satellite package's own table keyed by `block_id` — does not, and had no way to
learn about the copy: `cloneSection()` returns the new Section and the
source→copy correspondence is discarded inside the walk.

Translation is the first case (per-locale values live in their own table, and
duplicating a section must duplicate them), but the shape is general: per-block
analytics, A/B variants, review state.

The obvious alternative — return the correspondence alongside the copy — changes
a published interface's signature and breaks every implementor. A tagged
collection is additive: the cloner gains a constructor dependency, the interface
never moves, and an installation with no observers behaves exactly as before.

Contract for an observer:

- called once per copied block, **during** the walk, so `$copy` is not yet
  persisted and **has no id** — attach to the object, not to an identifier;
- the caller persists `$copy` after the walk, so an observer writing its own rows
  against it must let that flush commit both; do not flush here;
- stay cheap: this runs inside duplicate, paste and replace-content, all
  interactive.

The collection is a constructor default rather than a required argument so
building a cloner by hand — which tests and host scripts do — stays a
no-argument call.

`ColumnCloneObserverInterface` is the same seam one level up, for rows stored
beside a column (a translated tab title). Same contract, called once per
copied column, before that column's blocks.
