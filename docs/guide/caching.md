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
