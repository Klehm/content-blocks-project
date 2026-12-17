# Links to your pages

A link field accepts what the editor types: `https://…`, `/contact`, `#top`,
`mailto:…`. With a **link provider**, it also suggests your own pages as the
editor types. A suggestion the editor picks is stored as a **reference** to
the page, not as its URL. The URL is built each time the page renders.

So when you rename a slug, move a page or translate it, every link to it
follows, and no editor has to go back into the content.

## What the editor sees

Typing in a link field lists the matching pages, grouped by provider when
several answer. Picking one replaces the text with a chip: the page's title and
its current URL, plus `×` to go back to a typed URL. The arrows move through the
list, Enter picks, Escape closes it.

Anything that reads as a URL already (`/…`, `#…`, `https:…`, `mailto:…`) is
not searched: it is stored as typed.

Without any provider registered, the field is a plain URL input, as before.

## Writing a provider

Implement `ContentBlocks\Link\LinkProviderInterface`. It is autoconfigured: a
service implementing it is a provider.

```php
use App\Entity\Page;
use ContentBlocks\Link\LinkContext;
use ContentBlocks\Link\LinkProviderInterface;
use ContentBlocks\Link\LinkSuggestion;
use ContentBlocks\Link\ResolvedLink;

final class PageLinkProvider implements LinkProviderInterface
{
    public function __construct(
        private readonly PageRepository $pages,
        private readonly UrlGeneratorInterface $urls,
    ) {
    }

    public function getKey(): string
    {
        return 'page'; // stored in every reference: never change it
    }

    public function getLabel(): string
    {
        return 'Pages';
    }

    public function search(string $query, LinkContext $context, int $limit): array
    {
        return array_map(
            fn (Page $p) => new LinkSuggestion((string) $p->getId(), $p->getTitle(), $this->url($p, $context->locale)),
            $this->pages->search($query, $limit),
        );
    }

    public function resolveMany(array $ids, LinkContext $context): array
    {
        $links = [];
        foreach ($this->pages->findBy(['id' => $ids]) as $page) {
            $links[(string) $page->getId()] = new ResolvedLink($this->url($page, $context->locale), $page->getTitle());
        }

        return $links;
    }

    private function url(Page $page, ?string $locale): string
    {
        return $this->urls->generate('page_show', ['slug' => $page->getSlug(), '_locale' => $locale ?? 'en']);
    }
}
```

The four methods:

| Method | Called | Returns |
|---|---|---|
| `getKey()` | always | the provider part of a reference, `[a-z0-9_]+`. Two providers cannot share one |
| `getLabel()` | when suggesting | the heading of this provider's group, a string or a `TranslatableInterface` |
| `search()` | as the editor types, `''` on an empty field | at most `$limit` suggestions. `LinkSuggestion::$hint` is shown under the label: the URL, a breadcrumb |
| `resolveMany()` | at every render that holds a reference | the link of each id, keyed by id. An id left out, or mapped to `null`, does not resolve |

`resolveMany()` receives **every id a page links to in one call**, so a page
with thirty buttons costs one query. Answers are kept for the rest of the
request.

`LinkContext` carries the render `mode`, the `locale` and the `area` doing the
linking (for `search()` to scope on). Use the mode to resolve an unpublished
page in the preview only:

```php
if ($context->mode === RenderMode::PUBLIC && !$page->isPublished()) {
    continue; // not resolved: the public page shows no link
}
```

`search()` runs in the builder, behind `AccessCheckerInterface::canEdit()` on
the area. Do not suggest what the editor may not see.

## The stored value

A reference is a string: `cb-link:{provider}:{id}`, optionally followed by
`#fragment` (`cb-link:page:42#pricing`). The id is percent-encoded, so it may
hold any character. A URL stays a plain string. Data written before this
feature is unchanged, and needs no migration.

`ContentBlocks\Link\LinkReference` reads and writes one:

```php
LinkReference::create('page', 42, 'pricing')->token(); // cb-link:page:42#pricing
LinkReference::parse($value)?->id;                     // '42', null for a URL
```

## Where references are resolved

A block data resolver, last in the chain, replaces each reference of the
payload with its URL before the view runs. Views receive URLs only, and so does
the [headless JSON](./headless.md). A reference that does not resolve becomes
`''`: the kit's button renders `href="#"`, its image renders no link.

The builder's preview resolves in preview mode, the public page in public
mode, each in the locale it renders in.

## In your own blocks

Use `ContentBlocks\Form\Type\LinkType` for a field that points at a page. It
extends `UrlType`: the AI actions, the content schema and the i18n workbench
treat it as a URL.

```php
use ContentBlocks\Form\Type\LinkType;

$builder->add('url', LinkType::class, [
    'label' => 'Link',
    'cb_translatable' => true,
]);
```

On save, the field refuses a reference to an unknown provider or to a page that
does not resolve. A typed URL is not checked by `LinkType`: add your own
constraints for that, as the kit does with its `SafeLinkConstraint`.

The kit's link fields are `LinkType`: `button`, `button_group`, `card`,
`gallery`, `image` and `breadcrumb`. `embed` and `video` point at media, not at
pages, and stay as they were.

## Links to other areas

The core ships one provider, off by default: it suggests the other content
areas, labelled by your
[`ContentAreaProviderInterface`](./host-services.md#contentareaproviderinterface-replace-content-picker)
and linked through your `ContentAreaUrlResolverInterface`.

```yaml
content_blocks:
    links:
        areas: true
```

It searches text only with a `ContentAreaProviderInterface` of your own: the
default one matches ids, so with it a text query suggests no area. Its links
are tagged with the target area, so the target's Publish frees the pages
linking to it.

## The render cache

With the [render cache](./caching.md) on, a page is rendered once per Publish.
A slug renamed in your admin does not publish the pages linking to it, so tell
the cache yourself: every render holding a reference is tagged
`LinkCacheTags::for($provider, $id)`.

```php
use ContentBlocks\Link\LinkCacheTags;
use ContentBlocks\Rendering\Cache\RenderCacheTags;

// After the slug change is flushed:
$renderCacheTags->invalidate(LinkCacheTags::for('page', $page->getId()));
```

A Doctrine listener collecting renamed pages in `preUpdate` and invalidating
in `postFlush` does it in one place; the sandbox's
`App\ContentBlocks\Link\PageSlugCacheListener` is one. A provider can add tags
of its own through `ResolvedLink::$cacheTags`.

The tag reaches the package's render cache only. Your own HTTP cache, and a
[headless](./headless.md) client caching the JSON, keep the old URL until the
next Publish of the linking page, unless they listen for the same change.

This is the one case where the public page changes without a Publish, and it
is what the feature is for. No builder action does it.

## In other languages

A reference resolves in the locale of the render: your provider receives it in
`LinkContext::$locale` and returns the URL for that language. A German page
links to the German page with nothing translated.

With [content translation](./translation.md#links), a link field is *shared*
until a language points elsewhere: it does not count against the page's
progress, machine translation skips it, and the workbench row offers the same
page search as the builder.

## In rich text

With a link provider, the link dialog of the kit's `rich_text` block lists your
pages: TinyMCE under *Link list*, CKEditor as one button per provider under the
URL field. A pick writes the reference into the `href`, and the render turns it
into the URL like any other. A link whose target is gone loses its tag and
keeps its text: no dead link on the page.

The dialog has no search box, so it lists the 50 most relevant targets your
`search()` returns for an empty query. A host that sets TinyMCE's own
`link_list` keeps it. A host that sets CKEditor's `link.allowedProtocols` gets
`cb-link` added to its list.

## Export between sites

An export carries, beside the content, the URL and label each reference had
(`extensions."content-blocks/links"`). On import, a reference this site
resolves is kept: it is the same site, or ids that are the same on both. One
it does not resolve becomes the URL it had at export, fragment kept, so the
link still goes somewhere and the editor can point it at a page again.

An id that exists on both sites but names different pages cannot be told
apart: prefer stable ids (a slug, a SKU) where you have one.

## Not yet

- **Links in translations on export.** A reference inside a translated value
  travels as is with the translations, without the fallback above.
