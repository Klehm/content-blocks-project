# Link references — linking to a host's page, not to its URL

Every link field in the kit used to store the URL the editor typed. A link to
one of the host's own pages was therefore a copy of that page's URL at the
moment it was typed. A renamed slug, a moved or deleted page broke every link
to it silently, and the only fix was to find each block and retype the link. A
multilingual site had the same problem once per locale.

Now the editor can pick a target from suggestions supplied by the host. The
block stores **a reference** to the target, and the URL is built at render
time, in the locale of the render. Integrator guide:
[links.md](../guide/links.md).

Built: the core seam, the resolution, the field, the cache tags, the `area`
provider, the kit's fields and translation. Not built yet: see
[What is left](#what-is-left).

---

## The stored value is a string token

```
cb-link:{provider}:{id}[#fragment]
```

- `provider`: `[a-z0-9_]+`, the key of a `LinkProviderInterface`.
- `id`: the provider's id, percent-encoded, so it may hold `:` or `/`.
- `#fragment`: optional, `[A-Za-z0-9._~-]+`, written over the resolved URL's
  own fragment.

`LinkReference` is the one reader and writer of that shape.

### Why a string, not an object

An object (`{provider, id, url, label}`) was the other option. It would carry a
fallback URL and a label, but it would cost more than it gives:

| Concern | String token | Object |
|---|---|---|
| Data already stored | stays valid: a URL is still a URL | every `url` field changes type |
| Migration | none | one per host, plus i18n rows |
| Headless JSON | same shape | breaking change for every client |
| `SafeLinkConstraint`, AI schema, `FormSchemaMapper` | still a string | each needs a new case |
| Rich text (`<a href>`) | **the same token fits in an `href`** | impossible |
| i18n | a translated value is a string, like today | the translation payload is a flat map of strings |

The last two rows decided it. A reference has to work in `rich_text` too, and
the i18n payload is `path → string`: an object would need its own storage.

### Fails closed without the feature

`cb-link` is not in `SafeLink::SCHEMES`. A token that reaches a view
unresolved (a host renderer that skips the resolvers, a satellite gone) goes
through `cb_kit_safe_url`, which turns it into `''`, and the button renders
`href="#"`. No unknown scheme reaches the markup.

---

## Resolved at render

`LinkTokenResolver` is a `BlockDataResolverInterface` at priority **-256**,
last in the chain. The order matters twice:

- after the i18n resolver (128), so it reads the token the current locale
  holds, the source's or a translator's;
- after any host resolver at the default priority, so a resolver that injects
  a reference gets it resolved.

It walks the payload's strings and replaces each one that is a whole token. It
does not need to know which fields are links, so a host's block with a
`LinkType` field works with nothing to declare. A token that does not resolve,
malformed or unknown provider included, becomes `''`.

The headless render goes through the same resolvers, so a client receives URLs.

### One batch per page

`resolveMany()` takes every id at once, so a page with thirty buttons costs one
query per provider, not thirty. Resolving block by block would still be one
call per block, so before resolving a block's own tokens the resolver
**warms** on the whole area: it collects the tokens of every block of the area
(draft or published by mode) and resolves them in one go, once per area, mode
and locale (`LinkResolver::warm()`).

The warm-up walks only Doctrine collections that are **already initialized**.
A full render has loaded the tree (`ContentAreaTreeLoader`), so it gets one
batch. A single-block render (hot reload, a dependent) has not, and loading the
whole area to save one query would be the wrong trade: it resolves its own
tokens alone. This is why no hook was added to `RenderTree`, which the spec had
left open.

Answers are memoized per request, keyed by mode, locale and reference.
`LinkResolver` implements `ResetInterface` ([worker-mode.md](worker-mode.md)).
The area is not part of the key: `LinkContext::$area` is for `search()` to
scope on, and a resolution must not depend on it.

A provider that throws costs its links (logged, resolved to nothing), never the
page.

---

## The field

`LinkType` extends `UrlType`. That one choice means the AI actions
(`AiFieldTypeExtension`), the content schema (`FormSchemaMapper`) and the
workbench already treat it as a URL, since they walk the parent chain. The
i18n `FieldMetadataReader` walked it for media only; it now walks it for its
other widgets too, **after** the rich-text check, so a rich-text type built on
`TextareaType` keeps reading as `html`. Without that, a fallen-back link
would have received a `_lang` marker meant for text.

**Validation on save** is a `POST_SUBMIT` listener, like the section anchor:
the kit replaces `constraints` wholesale, so an option would be lost, and a
bare form factory has no validator. It refuses an unknown provider or a
malformed token (`cb.link.invalid`) and a target that does not resolve in
PREVIEW (`cb.link.not_found`). A target deleted later renders no link instead.
A typed URL is left to the caller's constraints: the kit's
`SafeLinkConstraint(references: true)` lets a token through, and only there.

**The widget** (`cb_link_widget`) renders the real input plus a chip and an
empty listbox. With no provider registered it is the plain input. Things that
bit, in the controller (`cb-link`):

- `cb-autosave` saves on Enter and on `focusout`. Picking with Enter stops the
  event; picking with the mouse happens on `mousedown` with `preventDefault()`,
  so the input never blurs and no half-typed query is saved over the pick.
- A value set from JS fires nothing, and Live reads a field on `change`: the
  pick dispatches `input` then `change`.
- The list is `data-live-ignore`: the save's re-render would otherwise morph
  away the options the controller built. The chip is rendered server-side
  (`buildView()` resolves the token), so a morph keeps it.
- Escape is stopped: the builder closes panels on Escape.
- An answer to an older query is dropped (a request counter), and anything
  that reads as a URL already is not searched.

Accessibility follows the ARIA combobox pattern: Tab leaves the field, the
arrows move `aria-activedescendant`. Four points are easy to lose:

- A pick hides the input, which held the focus: the focus goes to the chip's
  ×, named after the page (*Remove the link to About*), not to `<body>`.
- The listbox holds options only. The count and "nothing found" go to a
  `role="status"` region beside it; the count is only heard, the message is
  also shown.
- Two providers or more: each one is a `role="group"` labelled by its heading.
- The listbox is named after the field's label.

`cb-autosave` used to cancel every Enter in the form. A cancelled Enter on a
button is a click that never happens, so the × could not be pressed from the
keyboard, and nor could any other sidebar button. It now leaves buttons, links
and `<summary>` alone, submit buttons excepted.

A save still in flight when the editor acts again (a pick, then × at once) is
answered with the old state, and the morph put the chip back over the input
they were typing in, which lost the focus. While the focus is inside the
field, the controller snapshots it on Live's `render:started` and puts it back
on `render:finished`, before the browser drops the focus of a hidden input. A
legitimate server change cannot be lost that way: undo does not run from a
text input, which has its own.

What is typed is stored as typed: a query abandoned without a pick is a
relative link, as it would have been before the feature. A separate search box
would have made typing a URL a second mode.

**The endpoint**, `GET /area/{id}/links?q=&provider=`, needs `canEdit()` on the
area, caps each provider at 10 and leaves out a provider that throws. It is a
GET, so no CSRF token.

### The `area` provider is opt-in

`AreaLinkProvider` is built on `ContentAreaProviderInterface` and
`ContentAreaUrlResolverInterface`. The spec had it on whenever a URL resolver
was wired. It is off (`content_blocks.links.areas`) because the default area
provider labels rows `#12 — date` and matches ids only: every link field of a
host that never wrote one would have suggested noise. For the same reason, it
answers a text query with nothing when the area provider is the default one.

---

## The render cache

The render cache is keyed on the area's `published_revision`. A slug change on
the target does not publish the linking page. `LinkTokenResolver` tags the
render being stored with `LinkCacheTags::for($provider, $id)` for **every**
token, resolved or not: a page created later under a deleted id must free the
renders that showed a broken link. A provider adds its own through
`ResolvedLink::$cacheTags`; the `area` provider adds `cb_area_{id}` of the
target, which its Publish invalidates.

The tag is `cb_link.{provider}.{id}`. The dot cannot appear in a provider key,
so `a_b`+`c` and `a`+`b_c` cannot collide. An id holding a character a cache
tag refuses (`{}()/\@:`) or longer than 64 is hashed.

**A deliberate exception** to "the public render changes only on Publish": no
builder action changes the published page, but a host action now can, and
that is the point. The immutability nets are unaffected.

---

## In rich text

The token fits in an `href`, so rich text needed no new storage, only three
things.

**The dialogs.** `AbstractRichTextEditor` renders `links: '1'` when the core's
`LinkProviderRegistry` has a provider (bound with `ignoreOnInvalid()`, since
the kit's floor predates it). The adapters then ask the suggestions endpoint
with an empty query and `limit=50` (`fetchLinkGroups()` in
`assets/lib/rich_text.js`): a dialog has no search box, so it gets a longer
list rather than a typed query. TinyMCE takes it as `link_list`, a function it
calls on each opening, nested by provider when there are two or more.
CKEditor 5 takes one `LinkUI.registerLinksListProvider()` per provider after
`create()`, `getItem(href)` naming the target in the link preview and
`navigate` swallowing a click there (there is no page to open). A host's own
`link_list` wins; a failed fetch is an empty list.

**CKEditor's protocol list.** The editing view runs every `href` through
`link.allowedProtocols` and shows `#` for one it does not know. That option
*replaces* CKEditor's default (`https?`, `ftps?`, `mailto`) rather than adding
to it, so the adapter writes the default plus `cb-link`, or the host's list
plus `cb-link`. The data output never went through it: the stored HTML was
right before, only the preview balloon was not.

**The render.** `LinkTokens` (`@internal`) is the one reader of references in
a payload, shared by `LinkTokenResolver` and the transfer extension: a whole
value, or the `href` of an `<a>` in HTML (a regex on the one attribute, not a
DOM parse of every rich-text field on every render). A resolved `href` is
escaped back into its attribute; an unresolved one **unwraps** the anchor,
keeping its inner HTML. An empty `href` would still be a link, to the page
itself, which is worse than plain text.

The sanitizer needed no change: resolution runs in the data resolver chain,
before the view's `cb_kit_rich_html`, so the sanitizer only ever sees URLs, and
a token that did not resolve is gone before it gets there. The headless
`KitJsonNormalizer` reads the same resolved data.

---

## Export between environments

`LinkTransferExtension` (core, `@internal`, key `content-blocks/links`) writes
`{targets: {"page:42": {url, label}}}` for every reference the exported blocks
hold that resolves (PREVIEW, source locale). On import, a reference the
importing site **does not** resolve is replaced by its carried URL, fragment
kept, in the draft data; one it resolves is kept. Trusting a resolving id is
the choice: an import into the same site (the common case: copying a page)
must keep its references, and comparing URLs across two sites would compare
two hosts. The fragment is input: a URL must be relative or http(s), mailto or
tel to be used.

What it does not reach: references in i18n's translation rows, which travel in
their own fragment. They resolve or render nothing, as before.

---

## What the other copy paths do

| Path | Behaviour |
|---|---|
| Clipboard, section templates, duplicate, *Insert content* | the token is a string and travels as is; same site, same ids, it resolves. A paste replays the form, so a token that does not resolve on the target site is dropped and reported |
| Export / import | see [above](#export-between-environments) |
| Undo | a token is a value like any other in `draft_data` |
| Asset GC | a token is not a file path |
| AI schema / AI writes | the schema says string, `uri-reference`; a model writes URLs |

---

## What is left

Translation is built ([i18n.md](i18n.md#link-fields)), so are rich text and
export ([above](#in-rich-text)).

Open questions: a `linkRef` in the headless JSON for a client that routes
internally; the target's section anchors as suggestions.
