# Forms, defaults and styling

Integrator-facing versions: [../guide/custom-blocks.md](../guide/custom-blocks.md)
and [../guide/styling.md](../guide/styling.md).

## The block form is the whitelist

A block's `data` is never written raw. `BlockComponent::persistDraft()` submits
the form built by `buildForm()` and writes `$form->getData()` only on success,
which gives two guarantees for free:

- **Key whitelist** — a compound form maps only its declared children, so an
  unexpected key in the POST is dropped before it reaches `data`.
- **Value validation** — each field's `constraints` run on submit, and a value
  that fails them is never written. Nested collections validate through their
  `entry_type`. What happens to the *other* fields of an invalid form is the
  next section.

There is deliberately no `sanitizeData()` / `getAllowedDataKeys()` hook: a custom
block secures its data purely by what it declares.

### An invalid field does not hold the others

The sidebar autosaves the whole form on every change. When every field had to
be valid for anything to be written, an `alert` whose required text was still
empty could not change its type: the save failed, the preview did not move, and
closing the sidebar lost the change without a word. The error also landed on the
text, a field the editor had not touched yet.

`BlockComponent::validData()` now does two things:

- **It saves what is valid.** A top-level field that fails its constraints keeps
  its stored value (the draft, defaults filling the holes, the same data the
  form starts from); every other field is written. No invalid value reaches
  `data`, so the whitelist above still holds. If nothing valid changed, nothing
  is written and no save event is dispatched. An error on the form itself, a
  constraint across fields, still holds the whole save: there is no single field
  to fall back on.
- **It shows errors where the editor has been.** Live Components keeps
  `validatedFields`, the model of every field the editor changed. The form is
  still validated in full, then errors are cleared from every other field, and
  `isValidated` goes back to `false` so later renders keep validating field by
  field. The form view is built again, since the first one was built with every
  error.

The granularity is the top-level field: one invalid entry in a collection keeps
the whole collection at its stored value until it is fixed. Their input stays in
the form.

That granularity is why "errors where the editor has been" has an exception:
**an error that holds an edit is shown, touched or not.** A button whose link
was refused long ago kept its group from saving: a new label was dropped, every
request answered 200, and nothing said why. So when a touched field sits inside
an invalid top-level field, all the errors of that field stay. The same goes for
a collection whose entries were added, removed, duplicated or reordered, which
touches no field; there, empty fields stay quiet, since an entry just added is
not filled in yet. `cb-collection-sort` unfolds an entry when an error appears
in it.

`validData()` also resets a form already submitted. Live batches the actions
queued behind a slow request and runs them on one component; it resets the form
between two submits only when a form view exists, and the view is null after an
invalid save (see above). The second save then threw `AlreadySubmittedException`.

### Why the block form disables form-level CSRF

`BlockFormType` sets `csrf_protection => false`, which reads as a hole and is
not one. The form is only ever submitted through `BlockComponent`, a Live
Component, and three things already stand in front of it:

- the action endpoint requires an `Accept: application/vnd.live-component+html`
  header, which a cross-origin `<form>` cannot send — CORS blocks it;
- LiveProp values are signed with `kernel.secret` (HMAC checksum);
- authorization is enforced by `canEdit()` in `BlockComponent::save()`.

The reason it had to be turned off is narrower than the reason it is safe:
Symfony 7.2's stateless CSRF (token id `submit`) and the Live Component
hydrate/dehydrate cycle do not align, so the double-submit cookie and field token
mismatch on **every** save.

Revisit this if the form is ever rendered outside a Live Component — the whole
argument above collapses the moment a plain `<form>` can post to it.

## Why defaults are merged on form load

Both defaults providers — `BlockDataDefaultsProviderInterface` and its section
mirror `SectionSettingsDefaultsProviderInterface` — merge on **form load**, not
at render.

The reason is widgets with no "empty" state. A raw `<input type="color">` has no
way to say *nothing*, so an unset value shows the browser's own fallback
(`#000000`) and the editor sees a decision nobody made. Pre-filling the form
avoids that.

The mirror image, `withoutDefaults()`, strips default-equal entries again before
data flows to the decorator pipeline, so markup stays uncluttered when a user
saved values that happen to match the default.

Defaults merge recursively, so a provider can declare nested keys such as
`['styling' => ['backgroundColor' => '#eb0540']]`.

### The transparent-background default

`backgroundColor` defaults to `''` — no background — in both
`CoreBlockStylingDefaults` and `CoreStylingDefaults`.

`PaletteColorType` has a real "None" state, so the historical `#ffffff` pre-fill,
which existed only because a raw `<input type="color">` could not express
emptiness, is gone. Blocks and sections start transparent; picking White from the
palette applies a real `#ffffff`.

**Upgrade note:** a `#ffffff` already persisted now renders as a genuine white
background rather than as "unset".

## The styling data shape

`StylingBlockDecorator` reads the `styling` sub-form added by `BlockFormType` and
emits CSS custom properties plus utility classes that `styling.css` maps to real
properties. The section mirror is `StylingSectionDecorator`.

Under `$data['styling']`:

| Key | Shape |
|---|---|
| `padding`, `margin` | `{ desktop, tablet, mobile: BoxSpacing }` |
| `BoxSpacing` | `{ top, right, bottom, left: int, linked: bool }` |
| `backgroundColor` | `#hex` string |
| `maxWidth` | `{ value: int, unit: 'px' }` |
| `alignSelf` | `start` / `center` / `end`, honoured only when `maxWidth` is set |

Per-viewport overrides for padding and margin go through the same media-query
chain as sections. `maxWidth` and `backgroundColor` are not responsive.

## Why form extensions are a package seam

Every block is edited through the single `BlockFormType` — one form type, one
prefix, for all blocks. A stock Symfony `FormTypeExtension` matches by *class*,
so it would fire for every block and could not be scoped to one type. That is
why the package ships its own seam instead of leaning on the framework one.

An implementation carries `#[AsBlockFormExtension]` naming the block type **ids**
it targets, or `'*'` for all of them. Ids rather than classes, so the targeting
survives block subclassing and matches the config keys
(`content_blocks_kit.blocks.<type>`). Higher priority runs first, meaning its
fields appear earlier; equal priorities keep discovery order. The pairing and the
ordering are assembled at compile time by `BlockFormExtensionPass`.

Extensions run **after** the block's own `buildForm()`, so they can reference or
replace what it declared, and **before** `styling`, which `BlockFormType` appends
last so it always stays the final tab.

An added field round-trips like any other: the compound form maps its declared
children, so the value persists into `Block.data` as-is. Render it through a host
template override.

The seam is not add-only, because the builder handed over is the block's own:

- `$builder->remove('field')` drops a field. Its stored value is **frozen, not
  deleted** — the form's model data is the block's data array — and a POST still
  carrying the field is ignored, since only declared children map.
- Re-adding a child builder (`$b->add($b->get('url'))`) reorders the form, as
  children render in insertion order. Pass the *builder*, not the name, to keep
  the field's type, options and data.

## The cb_translatable option is a declaration

`TranslatableFieldTypeExtension` is a stock Symfony `FormTypeExtension` — not to
be confused with the per-block seam above — and its only job is to make the
`cb_translatable` option legal so a block can tag a field without Symfony
rejecting an undefined option.

The option carries **no behaviour**. The core never reads it at render or save
time, and with no translation package installed, tagging a field changes nothing.
It states that a field holds text an editor would want in another language;
`TranslatableFieldsInterface` reads the tags back.

It is `setDefined()` rather than `setDefault()` on purpose: an untagged field then
leaves no entry in the resolved options at all, so a reader can tell *not tagged*
from *tagged false* without every form in the app carrying the key.

The convention ships at 1.0 rather than with the translation package, so host and
kit blocks tag identically from day one — a package arriving later would find a
field set nobody had annotated.

**What to tag**: prose (headings, body copy, labels, alt text, captions) and link
targets, since a localized site routinely points at `/fr/contact`. **What not
to**: enums, colors, sizes and ids, which are the same in every language; a
locale payload carrying an untagged field is ignored at render.

Uploaded assets are deliberately left untagged by the kit: swapping a visual per
locale is an asset-management decision, not a text translation. Tagging one later
is purely additive, so a host that wants it can add the tag through a block form
extension.

## Why collection reorder and duplicate flush

Autosave is driven by a `MutationObserver` watching for **childList** changes.
Add and delete work with it: each adds or removes a DOM node the observer sees.

Reorder and duplicate do not. A reorder re-renders the *same positional widget
ids* with swapped values, and a duplicate reuses the next positional id — both
are in-place value changes with no childList mutation, so the observer never
fires and the edit would be silently lost. That is why
`moveCollectionItem()` and `duplicateCollectionItem()` persist the draft
themselves, on the same path as `save()`, and dispatch `cb:block:saved` to
reload the preview.

`$from`, `$to` and `$index` are 0-based **DOM** positions, which is why the
helpers work on a positional view and normalise keys to a contiguous `0..n` list
— the live collection re-renders positionally, so sparse keys left from an
earlier deletion are irrelevant. Both helpers return null on a no-op or an
out-of-range index, so the caller can skip the write entirely.

A duplicated entry is **stripped of the source's `_id`** before insertion. The
copy is a new entry and must not share an identity with the original, or anything
keyed per entry — translations first — would address both at once.
`persistDraft()` then mints a fresh one.

`persistDraft()` is the single funnel for every draft write, which is what makes
it the one place that can guarantee every collection entry carries a stable id,
including the ones just added or duplicated.

`collectionPropertyPath()` mirrors `LiveCollectionTrait::fieldNameToPropertyPath`,
which is private to the trait — hence the copy rather than a call.

## Which fields are translatable

`TranslatableFieldsInterface` answers *which of this block type's fields may be
translated?* by reading the `cb_translatable` tags off its **built edit form**,
not off a static declaration.

That is the same rule `BlockDataKeys` follows, for the same reason: it stays true
when a host adds fields through a form extension. A host adding a translatable
field to someone else's block gets it picked up for free.

Paths come back in form-declaration order, nesting dotted and collection entries
marked `[]` — `['title', 'items[].label']`. An unregistered block type yields an
empty list, the same *no shape to inspect, so nothing to report* rule the restore
paths use. `$data` is passed through to the builder because a block may declare
fields conditionally on its own values.

A collection has no children until it is bound to data, so its shape lives in
`entry_type`; the walk descends into a throwaway prototype of one entry and marks
the segment as repeating. Only the builder is created — no view, no data mapping
— the same cheap path `BlockDataKeys` takes.

**The core ships no consumer for this.** It is the allow-list a translation
package builds its per-field UI from, and the filter it applies when merging a
locale payload. It lives in the core so the *convention* is frozen with the 1.0
contract.

## PaletteColorType and its empty state

A row of swatches, one per palette colour, plus *None* and a *Custom…* swatch
revealing a free picker. It stores a single colour string (`''` for none): a `#hex`, or a palette
entry as declared, theme variables included (`var(--brand, #eb0540)`), so it is
a drop-in replacement for Symfony's `ColorType`.

The point of it is the **real empty state**. A raw `<input type="color">` always
carries a value, which is what forced the historical `#ffffff` default; *None* is
what lets the styling defaults be transparent instead. With an empty palette the
field still renders None / Custom…, so the type degrades to "a ColorType with
an off switch".

Three details that look incidental and are load-bearing:

- **`choice_translation_domain` is pinned to `content_blocks`.** The None and
  Custom… labels are core translation keys, so they must resolve in the core
  domain — not the field's `translation_domain`, which a host or kit block may
  point at its own catalog, where those keys do not exist and would render as raw
  keys. Palette entry labels are literal strings, so `trans()` passes them
  through untouched. (A child form does not inherit `translation_domain` when
  `ChoiceType` resolves `choice_translation_domain`; left at its null default the
  labels would fall back to the `messages` domain.)
- **A view transformer pins the empty state to `''`.** Without one,
  `Form::viewToNorm()` collapses `''` to null, and consumers would have to handle
  both.
- **`empty_data` is `''`** for the same reason one level up: when every child is
  empty Symfony bypasses the data mapper entirely.
- **A stored value outside the palette that is not a hex becomes a choice of
  its own** (a `PRE_SET_DATA` listener re-adds the `palette` child). The custom
  picker is an `<input type="color">`: handed `var(--old)`, it would show black
  and fail `#rrggbb` validation on the next save, losing a colour the editor
  never touched. Only the form built on that value offers it, so a POST cannot
  smuggle in a value the area does not already hold; the clipboard replayer
  judges on a form built from the defaults, where it is refused.

**The swatches are radios** (`expanded`, block prefix `cb_palette_swatches`,
themed in `cb_form_theme.html.twig`), each native input covering its swatch as
in `cb_icons`: keyboard, `.check()`, autosave and `cb-condition` see a plain
radio group. A `<select>` was the first version, and an `<option>` cannot be
painted reliably across browsers. The swatch is the colour's
`ColorPaletteRegistry::swatch()`, passed as `data-color` on the input and drawn through
`--cb-swatch`; a colour without one (a bare `var()`) reads as its label.

Showing and hiding the custom picker is driven by the generic `cb-condition`
Stimulus controller attached to the compound root, so no custom form-theme block
is needed and the type renders correctly in the section sidebar and the block
edit form alike.

## Where an extension lands in the sidebar

`SectionSettingsType` is extended the standard Symfony way, and the extra field's
value lands in the section's `draft_settings` JSON unchanged. To act on it at
render time, register a `SectionDecoratorInterface` that reads it.

Which **tab** a field appears in is decided by which type you extend, then by
its `cb_group`:

| Extend | Field appears in |
|---|---|
| `SectionSettingsType` | the *Structure* tab, or the tab its `cb_group` names |
| `StylingType` (or a sub-type) | the *Style* tab, sections and blocks alike |

`StylingType` is one compound type serving both sections and blocks; the
irrelevant fields are gated by boolean options (`include_min_height`,
`include_alignment`, `include_max_width`) rather than by two near-identical
types.

`alignSelf` is block-only and only meaningful once `maxWidth` is set — without
one the block stretches to fill its column and `align-self` has no visible
effect. The row is hidden until then by `cb-block-styling-form`.

`stylingCustom` is the progressive-disclosure switch. Off keeps the everyday UX
to a single preset dropdown, and **drops the `styling` subtree on save**, so
switching presets never fights stale field values. On reveals the fields
pre-filled from the preset, which then refine it — user values winning key by key
at render.

`columnWidths` is a CSV of percentages summing to 100, stored in one hidden
field. The visible presets and number inputs are rendered by the sidebar template
and kept canonical by `cb-section-settings-form`.

The `maxWidth` placeholder is kept in sync with the configured default even
though `CoreSectionDefaults` normally pre-fills the field, so the hint a user sees
after clearing it never lies.

### Why untouched fields are pruned on save

`SectionSidebarController::normalize()` recursively drops null, `''`, `false`
and arrays left empty after pruning, before the settings reach the JSON column.
`0` is kept — zero padding is a decision.

This is not tidiness. Untouched styling fields submit as **nulls**, and
persisting a null would mask a preset's value on the next sidebar prefill: the
merge order is defaults ← preset ← current, so an explicit null "wins" over the
preset it was supposed to fall through to.

Unchecked checkboxes — `stylingCustom`, the spacing *linked* toggles — prune the
same way, and their absence reads as false everywhere the settings are consumed.
That is also why turning `stylingCustom` off can drop the whole `styling`
subtree without leaving a marker behind.

### The responsive styling sub-types

`BoxSpacingType` is four sides plus a `linked` flag. The flag is *persisted* so
reopening the sidebar restores the UX state; the link sync itself is a Stimulus
concern (`cb-spacing-link`), not a server one.

`ResponsiveBoxSpacingType` and `ResponsiveLengthType` hold desktop / tablet /
mobile under fixed keys. The viewport switcher shows one set at a time but the
form always submits all three, and an unset tablet or mobile inherits from the
next-wider value through CSS variable cascading at render — so empty viewports
are not a bug.

## Sidebar tabs and panels

The integrator's side is [Laying out sidebar fields](../guide/sidebar-fields.md).
What follows is why it is built the way it is.

**The core's own fields carry their layout as view vars, not options.**
`SectionSettingsType` and `StylingType` set `cb_group`, `cb_panel`, `cb_icons`
and `cb_help_tooltip` on their children in `finishView()`, from constant maps.
Passing them as options would have been shorter, but an option only exists
where its extension is registered: every test (the kit's, i18n's, a host's)
building `BlockFormType` from a bare `Forms::createFormFactoryBuilder()` would
have failed with "the option cb_panel does not exist". `finishView()` only fills
a var that is still null, so a host re-adding a core field with its own
`cb_panel` keeps it. `IconChoiceTypeExtension::decorate()` is the one code path
for both, so a core field and a host field render identically.

**One panel open at a time is the browser's job.** Panels are `<details>`, and
the panels of a group share a `name`: an exclusive accordion, native since
Chrome 120 / Safari 17.2 / Firefox 130, degrading to independent panels
before. A scripted version would have had to survive Live's morph of the block
form; an attribute the browser enforces needs nothing. `cb_panels_exclusive`
drops the `name`, and is and-ed down the tree so one switch on the root form
also reaches the styling sub-form.

**Which panel is open** is decided on the server first — the one holding an
invalid field, else the first — and only then by `cb-tabs`' memory
(`sessionStorage`, per sidebar kind: `section`, `block:<type>`). A remembered
panel never overrides an error.

**Summaries are an attribute, not text.** `cb-tabs` writes the summary of a
panel to `data-cb-summary` and CSS prints it with `content: attr(...)`. Live's
external-mutation tracker restores attributes a script changed, not text
nodes, so text written into the header of the block form would vanish on the
next re-render. The summary reads the form rather than a per-field
declaration: desktop values of responsive fields, `0` for an empty side of a
four-sided box, a slider resting on its minimum as unset, an upload by its file
name. The columns panel has no named fields and passes a fixed summary.

**The native input covers its icon button.** The radio or checkbox is absolutely
positioned over the whole option at `opacity: 0`, not visually hidden in a
corner: a click lands on the input itself, so a real browser, the keyboard and
Playwright's `.check()` all behave as for a plain radio, with no
`{ force: true }` and no label indirection.

**The icon widget lives in `styling_widgets.html.twig`**, not in
`cb_form_theme.html.twig`, because it calls `cb_ui_icon()`: a theme that
references an unknown function fails to compile, and hosts and the kit render
`cb_form_theme` alone in their own tests. Both sidebars load
`styling_widgets` already.

**The icon registry has no cache.** It walks its providers on every lookup — a
few dozen per sidebar render over arrays of ~80 — which keeps it free of
mutable state, so it needs no `ResetInterface` under worker mode.

## Groups inside a panel

The integrator's side is
[Groups inside a panel](../guide/sidebar-fields.md#groups-inside-a-panel).

**`cb_fold` is a third level, under the tab and the panel.** It came from the
slider (below) and was made an option of `SidebarLayoutTypeExtension` so a
host and the kit get the same grouping. A run of neighbouring fields sharing
the value is one group; the `rows` macro of `_sidebar.html.twig` is the one
place that draws it. Three callers reach it: the `panels` macro for the fields
of a panel, the same macro for the flat fields between panels (kept together
as one run, or a group would be cut at each field), and
`form_widget_compound` of the theme for a compound field. That last one loads
the macros only when a child names a fold, so `cb_form_theme` still renders
alone where the `@ContentBlocks` namespace is not registered.

**A fold is an ordinary fold to `cb-tabs`.** Same markup as a panel
(`<details class="cb-panel cb-panel--sub">`), same target, so it gets a
summary and its place in the session memory for free. It has no `name` and a
group key of its own (`sub:<label>`), which makes folds independent where
panels are exclusive. Two things `cb-tabs` had to learn: a panel's summary
skips the groups inside it (they speak for themselves), and summaries are
read again on the tick after any field event, because `cb-condition` hides
rows on that same event and the two controllers run in no known order.

**An empty group hides itself in CSS.** `:not(:has(> .cb-panel__body >
:not([hidden])))`: when every row is hidden by its condition the header goes
too, with no condition to carry on the group and none to keep in step with
the rows.

**The popover is the browser's.** `cb_fold_display: popover` draws a link
(`popovertarget`) and a `<div popover>` holding the same rows, still inside
the `<form>`, so submission, autosave and `cb-condition` do not know the
difference. Native, because the top layer is the only thing that escapes the
sidebar's scroll clipping, and because Escape then closes the popover and
not the builder's modal `<dialog>` behind it, with no key handling of ours.
What the platform does not do, `cb-tabs` does:

- *Placement.* CSS anchor positioning was not relied on; `_placePopover()`
  sets `left`/`top`/`width` from the link and the sidebar, under the link or
  over it when there is more room, with the body scrolling past the room
  left. `toggle` fires a task after the popover shows, so `beforetoggle`
  hides it (`visibility`) until it is placed: without that it flashed in the
  top left corner. Replaced on resize and on any scroll.
- *Escape.* The keydown still bubbles to the builder's document handler
  (which closes the Navigator); it is stopped while a popover is open.
- *The preview.* A click in the iframe never reaches this document, so light
  dismiss does not see it. On the window's `blur`, a popover closes when
  focus went to an iframe that is not inside it (a rich-text editor in the
  popover keeps it open).
- *Errors.* The server cannot open a popover; a group marked
  `cb-fold-pop--has-error` is shown on connect.

A popover has no state to remember: it survives the Live re-render of a
block form because its open state is not an attribute, so the morph has
nothing to take back.

**The kit declares it as options, the core as view vars.** `ImageBlock` and
`VideoBlock` pass `cb_fold` like they pass `cb_translatable`; a bare form
factory building them needs `SidebarLayoutTypeExtension`, as it already
needed `TranslatableFieldTypeExtension`. The core's own types keep setting
the var in `finishView()`, for the reason given under
[Sidebar tabs and panels](#sidebar-tabs-and-panels).

## Slider options in groups

A slider grew to sixteen options, drawn as one flat list under the display
choice (and again in every block carousel), each with a paragraph of help.
Three things brought it back to a screen:

**Three folds, inside the panel.** `SliderFields::GROUPS` maps each option to
*Slides*, *Navigation* or *Motion*, and both forms (`SectionSettingsType`,
`SliderOptionsType`) set it on their children as `cb_fold` in `finishView()`.
A panel of their own was the other candidate and lost: the display choice
gates these fields, and the rule is that a gating field shares its panel, so
picking *Slider* must show something where the editor is looking. A popover
lost too: fifteen fields would scroll inside it, and it would cover the
sidebar while the editor watches the preview react.

**Long help moved behind the (i).** `SliderFields::TOOLTIPS` names the
options whose help is a short line plus a `cb_help_tooltip`.

**`content_blocks.slider.hidden_options` removes fields, nothing else.**
`SliderFields::hidden()` expands the list (an option whose master is gone
goes with it) and both forms `remove()` the children. Like `styling: false`
it is UI-only: a compound form writes its children into the array it was
given, so a stored `drag: true` survives a save from a form without the field
and still renders. Neutralising at render time was rejected: a config change
would then alter published pages, which only Publish may do. `perView` and
`enabled` are not hideable, and the config node is an enum so a typo fails at
compile time. The names are the block's keys; `SliderFields::SECTION` maps
each `slider*` setting to its option, so the one list covers both.

## Block decorators

`BlockDecoratorInterface` is the block-side mirror of
`SectionDecoratorInterface`: autoconfigured, called for every block being
rendered, and returning a `BlockDecoration` of classes, attributes and inline
styles derived from the block's data. Decorations are immutable and merged in
service order.

`BlockRestoreTally` is plumbing rather than a seam — it exists so the two replay
flows (area import, section-template insert) accumulate the same facts under the
same names instead of threading four by-reference parameters through their
builders. What reaches the caller is the flow's own result object.
