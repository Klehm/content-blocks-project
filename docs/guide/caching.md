---
title: Caching
---

# Caching

A page built with ContentBlocks changes on the public site only when an editor
clicks **Publish**. Typing in the builder, adding a block, undoing: all of it
writes the draft, and the published render stays the same, byte for byte. So
an area has one value that says when its public render last changed, and a
host can key its cache on it.

## What the area tells you

| Method | Value | Moves on |
|---|---|---|
| `ContentArea::getPublishedAt()` | the time of the last Publish, `null` before the first one | Publish, and *Publish* of one language in the translation workbench |
| `ContentArea::getPublishedRevision()` | `0`, then one more on each Publish | the same |

Discard does not move them: it puts the draft back on what is published, and
the page is what it was.

`getUpdatedAt()` is **not** the one to use: it moves on every draft write, so a
cache keyed on it would be dropped each time an editor types.

## HTTP cache in your controller

The response is yours: the page holds your layout, your menu, your session.
Give Symfony the area's date and revision, and conditional requests answer
`304 Not Modified` without rendering anything:

```php
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

public function show(Page $page, Request $request): Response
{
    $area = $page->getContentArea();
    $response = new Response();

    if ($area?->getPublishedAt() !== null) {
        $response->setEtag(sprintf(
            'page-%d-%s-r%d-%s',
            $page->getId(),
            $page->getUpdatedAt()->format('U'), // your own fields count too
            $area->getPublishedRevision(),
            $request->getLocale(),
        ));
        $response->setLastModified(max($area->getPublishedAt(), $page->getUpdatedAt()));
        if ($response->isNotModified($request)) {
            return $response;
        }
    }

    return $this->render('page/show.html.twig', ['page' => $page], $response);
}
```

Things worth knowing:

- **Your own fields are part of the page.** A title, a menu or a product price
  changes without a Publish. Put what you render beside the area in the ETag,
  or keep the max age short.
- **Never cache the preview.** The builder loads your page with `?cb_preview=1`
  and shows the draft. Skip the cache headers on that request, as above with
  the area's draft: test the query parameter, or your preview route.
- **The language is part of the key.** With `klehm/content-blocks-i18n`, a page
  renders once per language, and publishing one language moves the revision of
  the area for all of them.
- **A shared cache needs a purge.** With `setPublic()` and a `max-age`, Varnish
  or a CDN keeps the page until it expires. Purge it from a listener on
  `AfterContentAreaPublishEvent` ([Events](./events.md)).

The main sandbox does this on its JSON endpoint
(`App\Controller\HeadlessController`), pinned by `headless-render.spec.js`.

## The render cache

When the page around the area cannot be cached (a cart in the header, a
logged-in menu), the area itself still can. Turn the render cache on:

```yaml
# config/packages/content_blocks.yaml
content_blocks:
    render_cache:
        enabled: true
        pool: cache.app   # any PSR-6 pool service; tag-aware frees old renders
        ttl: 86400        # seconds
```

The public render of an area (`cb_render_content_area()`, `BlockRendererInterface::render()`)
is then stored once per published revision and language, and served from the
pool until the next Publish. Nothing else changes: the preview, the builder,
the headless JSON and single-block renders always render.

The key holds the area, its published revision, the language, the scheme, host
and base path (asset and image URLs carry them) and a token renewed with every
container build, so a deploy or a config change starts on new keys whatever the
pool. With a tag-aware pool (`tags: true` on a pool, or `cache.app.taggable`),
a Publish also frees the area's old entries (tag `cb_area_{id}`); otherwise
they expire with the `ttl`.

::: warning The cache sees Publish, nothing else
A script or a migration that writes `published_data` or published settings
directly is not seen until the next Publish of that area, or a
`cache:pool:clear`. Data the page reads from elsewhere is not seen either,
unless the render [is tagged with it](#what-else-the-render-depends-on). So is a template edit in an environment where the
container is not rebuilt: keep the render cache off in development.
:::

### A block that must not be cached

A block whose view changes without a Publish (a price, a stock level, a
greeting for the visitor) implements `UncachedBlockInterface`, a marker with no
method:

```php
use ContentBlocks\BlockType\AbstractBlockType;
use ContentBlocks\BlockType\AsContentBlock;
use ContentBlocks\BlockType\UncachedBlockInterface;

#[AsContentBlock]
final class ProductPriceBlock extends AbstractBlockType implements UncachedBlockInterface
{
    // ...
}
```

The rest of the area still comes from the cache. The block's view, what its
template prints inside the `cb-block` wrapper, is cut out of the stored page
and rendered on every request, with the published data, in one query for all
such blocks of the page. Its wrapper (classes, styling, order) and the CSS and
JS it declares are part of the stored page: they follow Publish, like
everything else.

If the renderer was replaced by one of yours, it does not mark these blocks;
an area holding one is then never stored, rather than frozen.

### What else the render varies on

The render is cached per area, revision and language. If a resolver, a
decorator or a view reads anything else (a currency, a customer group, an A/B
variant), add it to the key with a service implementing
`RenderCacheKeyPartInterface`. It is autoconfigured:

```php
use ContentBlocks\Entity\ContentArea;
use ContentBlocks\Rendering\Cache\RenderCacheKeyPartInterface;
use ContentBlocks\Rendering\RenderContext;

final class CurrencyKeyPart implements RenderCacheKeyPartInterface
{
    public function __construct(private readonly CurrencyContext $currency)
    {
    }

    public function keyPart(ContentArea $area, RenderContext $context): string
    {
        return $this->currency->getCode();
    }
}
```

Something that differs for every visitor belongs in an uncached block, not in
the key: a key per visitor stores one page per visitor.

### What else the render depends on

A block can show what another page or a feed owns: a carousel of pages, a
product list synced from an ERP. A Publish of the area does not see those
change. Tag the render with what it reads, and invalidate the tag when that
changes: every cached page carrying it is rendered again on its next request.

A resolver or a decorator injects `RenderCacheTags`:

```php
use ContentBlocks\Entity\Block;
use ContentBlocks\Rendering\BlockDataResolverInterface;
use ContentBlocks\Rendering\Cache\RenderCacheTags;
use ContentBlocks\Rendering\RenderContext;

final class PageCarouselResolver implements BlockDataResolverInterface
{
    public function __construct(
        private readonly PageRepository $pages,
        private readonly RenderCacheTags $cacheTags,
    ) {
    }

    public function resolve(Block $block, RenderContext $context, array $data): array
    {
        if ($block->getType() !== 'page_carousel') {
            return $data;
        }
        $pages = $this->pages->findForCarousel($data);
        foreach ($pages as $page) {
            // Invalidated by every Publish of that page: nothing else to do.
            $this->cacheTags->add(RenderCacheTags::area($page->getContentArea()));
        }

        return ['pages' => $pages] + $data;
    }
}
```

A view does the same with `cb_cache_tag()`, which prints nothing:

```twig
{{ cb_cache_tag('catalog') }}
```

The host invalidates its own tags where the data changes, a sync job for
instance:

```php
$this->cacheTags->invalidate('catalog');
```

- **An area's tag needs no listener.** `RenderCacheTags::area($area)` (Twig
  `cb_cache_area_tag(area)`) is the tag every Publish of that area already
  invalidates.
- **Tags need a tag-aware pool** (`tags: true`). On another pool they are
  ignored and `invalidate()` returns `false`: entries last until the `ttl`.
- **Without the render cache** the service does nothing, so a resolver can
  call it unconditionally.
- **The `cb_` prefix is the package's.** A tag holding one of `{}()/\@:` is
  refused at once.
- **Only what renders while the page is stored counts.** The view of an
  uncached block is redrawn on each request; tags it adds are not kept.

::: warning A resolver runs only when the page is rendered
On a hit, nothing renders: no resolver, no decorator, no view. A resolver with
a side effect, such as one that collects JSON-LD for the page `<head>` or
counts views, does nothing on those requests, and the `<head>` loses what it
collected. Collect such data outside the area render (from your controller, on
your own entities), or keep the block that needs it uncached.
:::

The main sandbox runs its browser suite with the render cache on, through
`App\ContentBlocks\Block\VisitorBlock` (uncached),
`App\ContentBlocks\Cache\SandboxRenderCacheKey` (a key part) and
`App\ContentBlocks\Block\PageTeaserResolver` (a tag, another page's area),
pinned by `render-cache.spec.js`.
