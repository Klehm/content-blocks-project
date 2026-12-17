# Link references — linking to a host's page, not to its URL

Working document. Nothing here is built yet. It is written down first because
the stored shape is hard to change once content exists in production.

**The problem.** Every link field in the kit (`button`, `button_group`, `card`,
`gallery`, `image`, `breadcrumb`) stores the URL the editor typed. A link to
one of the host's own pages is therefore a copy of that page's URL at the
moment it was typed. When the host renames a slug, moves a page or deletes it,
every link to it breaks silently, and the only fix is to find each block and
retype the link. A multilingual site has the same problem once per locale.

**The idea.** The editor picks a target from suggestions supplied by the host,
as the *Insert content* picker does. The block then stores **a reference** to
the target, and the URL is built at render time, in the locale of the render.

---

## The stored value is a string token

```
cb-link:{provider}:{id}[#fragment]
```

- `provider`: `[a-z0-9_]+`, the key of a host `LinkProviderInterface`
  (`page`, `product`, `area`…).
- `id`: the provider's id, percent-encoded, so it may hold `:` or `/`.
- `#fragment`: optional, written after the resolved URL (`#contact`, or a
  section anchor of the target).

Examples: `cb-link:page:42`, `cb-link:product:SKU-1029`,
`cb-link:area:17#pricing`.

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

The last two rows decided it. A reference has to work in `rich_text` too
(phase 3), and the i18n payload is `path → string`: an object would need its own
storage.

The lost fallback URL is covered differently: see
[A target that no longer resolves](#a-target-that-no-longer-resolves) and
[Export between environments](#export-between-environments).

### Fails closed without the feature

`cb-link` is not in `SafeLink::SCHEMES`. A token that reaches a view
unresolved (no provider registered, satellite removed, a host renderer that
skips the resolvers) goes through `cb_kit_safe_url`, which turns it into `''`,
and the button renders `href="#"`. No unknown scheme ever reaches the markup.

---

## What the host provides

```php
namespace ContentBlocks\Link;

interface LinkProviderInterface // autoconfigured, tag content_blocks.link_provider
{
    public function getKey(): string;   // 'page'
    public function getLabel(): string|TranslatableInterface; // picker group

    /** @return list<LinkSuggestion> at most $limit */
    public function search(string $query, LinkContext $context, int $limit): array;

    /**
     * @param list<string> $ids
     *
     * @return array<string, ?ResolvedLink> null = does not resolve
     */
    public function resolveMany(array $ids, LinkContext $context): array;
}
```

- `LinkSuggestion { id, label, ?hint }`: `hint` is what the picker shows under
  the label (the current URL, a breadcrumb).
- `ResolvedLink { url, ?label }`: `label` feeds the chip in the builder and the
  broken-link reports.
- `LinkContext { ContentArea $area, RenderMode $mode, ?string $locale }`:
  `mode` lets a provider resolve an unpublished page in PREVIEW and refuse it
  in PUBLIC; `area` is the page doing the linking (to exclude itself, to scope
  a multi-site search).

**`resolveMany` is a batch on purpose.** A page with thirty buttons must cost
one query, not thirty. The interface makes the N+1 impossible to write rather
than something a guide warns about.

### A provider ships: `area`

Two seams already answer the common case: `ContentAreaProviderInterface`
(search and labels, used by *Insert content*) and
`ContentAreaUrlResolverInterface` (the owner's public URL). An `AreaLinkProvider`
built on both gives internal links **with no host code**. With i18n installed,
it resolves through `LocalizedPageUrlResolverInterface` instead, the seam
`cb_i18n_hreflang()` already uses, and falls back to the default resolver when
it returns `null`.

It is registered only when the host has wired a real URL resolver (the default
`NullContentAreaUrlResolver` throws): an `area` provider that throws on every
render would be worse than none.

---

## Resolution happens at render, in one pass

A core `LinkTokenResolver` implements `BlockDataResolverInterface` and runs
**after** the i18n resolver, so it sees the token the current locale reads
(source or translated):

1. Walk the block's data and collect every string that **starts with**
   `cb-link:` (field values), plus every `href="cb-link:…"` inside a string
   (rich text, phase 3).
2. Group the ids per provider, call `resolveMany()` once per provider.
3. Write the URL (`url` + `#fragment`) in place of each token.

The walk is form-agnostic: it does not need to know which fields are links,
so a host's own block with a `LinkType` field works with nothing to declare.

**Batching across the area.** Resolving block by block would still make one
call per block. Before an area renders, the resolver is warmed with every
block it is about to render (the same move as i18n's `TranslationStore` warm-up
and `PrefetchingContentAreaNormalizer`). Its memo is request-scoped and the
service implements `ResetInterface` ([worker-mode.md](worker-mode.md)). A
single block render (hot reload, `dependents`) misses the warm-up and resolves
its own tokens: one batch for one block, still correct.

Open question: the exact hook for the warm-up. `RenderTree` walks the blocks
once for both the HTML and the headless render, so it is the natural place, but
it is `@internal` and a pre-render listener there is new.

**Headless gets it for free.** The JSON render uses the same `RenderTree` and
the same resolvers, so a client receives the resolved URL. Whether it should
also receive the reference (`linkRef: "page:42"`, for a client that routes
internally) is left open; nothing is lost by adding it later.

**Views do not change.** They receive a URL and keep `cb_kit_safe_url`: a
resolved URL is still checked, since nothing makes a host provider more
trustworthy than stored content.

---

## The field: `LinkType`

A core form type (`cb_link`), a text field with suggestions:

- typing queries `GET /area/{id}/links?q=&provider=` (CSRF not needed for a
  GET, `canEdit()` on the area, ≤ 10 results per provider, grouped by
  provider label);
- picking a suggestion stores the token and turns the field into a **chip**:
  icon, label, resolved URL in small text, `×` to go back to a free URL;
- typing anything else stores it as typed: an external URL stays a first-class
  value, not a second mode;
- with no provider registered the field renders as a plain `UrlType`-like
  input: no suggestions, no chip, nothing that suggests a missing feature.

The chip reads its label and URL from the same resolver (`resolveMany`, mode
PREVIEW, the builder's locale), so the sidebar shows what the page will link
to, not what was true when the link was picked.

**Validation on save.** A `LinkTargetConstraint` refuses a token whose provider
is unknown or whose id does not resolve *at save time*. A free URL keeps
`SafeLinkConstraint`. The token is a scheme, so `SafeLinkConstraint` must let
`cb-link:` through when the field is a `LinkType`, and only there.

The kit moves its `url` fields to `LinkType` (`button`, `button_group` items,
`card` items, `gallery` items, `image`, `breadcrumb` items). `embed` and
`video` stay as they are: they point at media, not at pages.

---

## Translations: one reference, one URL per locale

This is the strongest argument for a reference. The locale goes into
`LinkContext`; the provider returns `/en/about` for `en`, `/fr/a-propos` for
`fr`. A page with no `de` version is the provider's call: the source-locale
URL, or `null`.

The workbench preview already renders in the target locale
(`PreviewLocaleListener`), so a link there resolves as it will on the
published page.

**The field stays `cb_translatable`.** The kit's `url` fields are translatable
today, and a translator can still point the German button at a *different*
page. But a token gets the rule [localized media](i18n.md#localized-media)
already follows, decided on the field being a `LinkType`:

- **Progress.** A link with no translation is *shared*, out of
  `TranslationProgress`. Otherwise every button would park a page below 100%
  for work nobody has to do. No `FieldStatus` case (frozen API): *shared* is a
  presentation of `missing`.
- **Machine translation.** Link fields are left out of the batch, a token
  included. An engine would return `[DE] cb-link:page:42`.
- **The workbench row** shows the source chip and, on the target side, the same
  picker as the builder, with *Same as source* as the empty state.

A translation row written before this change holds a plain URL; it keeps
overriding the source, exactly as today.

---

## The render cache

The render cache is keyed on the area's `published_revision`. A slug change on
the target does not publish the linking page, so a cached render would keep
the old URL. The tool for this exists: `RenderCacheTags` ([rendering.md
#the-render-cache](rendering.md#the-render-cache)), the same mechanism the
sandbox's `PageTeaserBlock` uses.

- While resolving, `LinkTokenResolver` tags the render being stored with
  `cb_link_{provider}_{id}` (`RenderCacheTags::add()`), for every token,
  resolved or not: a page created later under a deleted id must free the
  renders that showed a broken link.
- The host calls `RenderCacheTags::invalidate()` when a target changes or is
  deleted. A public `LinkCacheTags::for('page', 42)` builds the tag so the host
  never spells it.
- The `area` provider needs nothing from the host for areas: Publish already
  invalidates `cb_area_{id}`, so its resolver also tags `cb_area_{id}` of the
  target. A host whose URL depends on its own entity (a slug on `Page`) still
  invalidates that.

Two limits the guide must state plainly:

1. **The host's own cache** (HTTP, Varnish, a key built on
   `published_revision`, see [caching.md](../guide/caching.md)) and **headless
   clients** do not see the tag. They keep the old URL until the next Publish,
   or until they listen for the same change.
2. **This is a deliberate exception** to *the public render changes only on
   Publish*. No builder action changes the published page (the immutability
   nets are unaffected), but a host action now can, and that is the point of
   the feature. Written here so nobody "fixes" it.

---

## A target that no longer resolves

`resolveMany()` returns `null` for the id: deleted, unpublished, out of the
locale.

- **Public render:** the field value becomes `''`. The kit's views already
  handle an empty URL (`href="#"` for a button); for a rich-text link, the
  `<a>` is unwrapped and its text kept. A dead link is worse than no link.
- **Builder:** the preview marks the element (a `data-cb-link-broken`
  attribute, styled under the chrome only) and the chip in the sidebar reads
  *Target not found*.
- **SEO audit:** a check `broken-internal-link` over the preview markup, the
  finding focusing the block like the others ([seo.md](seo.md)).
- **CLI:** `content-blocks:links:check [--area=] [--format=json]` lists every
  token that does not resolve, published and draft, per locale. No scheduler
  ships, as for the asset GC.

---

## What the other copy paths do

| Path | Behaviour |
|---|---|
| Clipboard, section templates, duplicate, *Insert content* | the token is a string and travels as is; same site, same ids, it resolves |
| Undo | a token is a value like any other in `draft_data` |
| Asset GC | a token is not a file path; `AssetReferenceCollector` ignores it |
| AI schema / AI writes | the schema describes the field as a string; a model writes free URLs. Exposing link suggestions to the model is out of scope |

### Export between environments

Ids belong to a database. An area exported from staging and imported into
production carries tokens whose ids may point at another page or at nothing.

Phase 1 documents it: internal links are references, an import into another
site resolves them against that site. Phase 3 adds a transfer fragment
(`extensions."content-blocks/links"`, through
`ContentAreaTransferExtensionInterface`) carrying, per token, the URL and label
it resolved to at export. On import, a token that does not resolve is offered
back as its exported URL. Stable keys (a provider exposing a slug as its id)
avoid the problem entirely, and the guide recommends them where the host has
one.

---

## Phases

1. **Core and kit.** `LinkProviderInterface`, `LinkTokenResolver` with the
   area warm-up, `LinkType` and its endpoint, `LinkTargetConstraint`, the cache
   tags, the `area` provider, the kit's link fields on `LinkType`. Sandbox: a
   `page` provider over `App\Entity\Page` with a slug, plus a fixture route that
   renames a slug and invalidates the tag. Specs: pick a page, rename its slug,
   the public page follows (render cache on); a deleted target renders no link;
   a free URL still saves.
2. **i18n.** The *shared* rule, links out of the machine-translation batch,
   the picker in the workbench, a `de` render resolving the `de` URL.
3. **Rich text and transfer.** The TinyMCE `link` plugin and CKEditor's link
   UI fed by the same endpoint, `href` tokens resolved and unwrapped when
   broken, the sanitizer allowing `cb-link:` only before resolution, and the
   export fragment.

## Open questions

- The warm-up hook in `RenderTree` (see above).
- `linkRef` in the headless JSON.
- Section anchors of the target as suggestions (`#fragment`), read from the
  target's published sections through `SectionAnchor`.
- Whether `newTab` should default to on for an external URL once internal links
  are distinguishable. Probably not: it would change existing pages.
