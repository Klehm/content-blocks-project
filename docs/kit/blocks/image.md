---
title: Image block
---

# `image` — Image

> A single image with size, fit, alignment, link, caption and rounded corners.

![The image block, rendered](/screenshots/kit/image.webp){.cb-kit-shot}

Displays one image with a rich set of presentation controls: a size preset (`sm`/`md`/`lg`/`full`) or a fully custom width/height, object-fit (`cover`/`contain`), horizontal alignment, an optional link wrapper, a caption, and per-corner border radius. Uploads go through the core upload brick (`ImageUploadType` + `/_content-blocks/upload`).

## When to use

Any standalone image: hero, inline figure, logo, illustration.

## Configuration

Configure under `content_blocks_kit.blocks.image` (see [Configuring blocks](../configuration.md) for how the levers combine).

#### Choice fields

Selectable values. Restrict or reorder them per host with `choices:` (the default is shown in **bold**).

| Field | Values |
| --- | --- |
| `size` | `sm`, **`md`**, `lg`, `full`, `custom` |
| `ratio` | **`auto`**, `16-9`, `4-3`, `3-2`, `1-1`, `3-4` |
| `fit` | **`cover`**, `contain` |
| `align` | `start`, **`center`**, `end` |

#### Default data

Initial values for a new block. Override per host with `defaults:`.

| Field | Default |
| --- | --- |
| `src` | `''` |
| `alt` | `''` |
| `size` | `md` |
| `customWidth` | `600` |
| `customHeightAuto` | `true` |
| `customHeight` | `400` |
| `customHeightTablet` | `null` |
| `customHeightMobile` | `null` |
| `ratio` | `auto` |
| `fit` | `cover` |
| `align` | `center` |
| `url` | `''` |
| `newTab` | `false` |
| `caption` | `''` |
| `borderRadius` | `{"desktop":{"linked":true}}` |

#### Example

```yaml
# config/packages/content_blocks_kit.yaml
content_blocks_kit:
    blocks:
        image:
            choices: { size: [sm, md] }   # restrict / reorder the picker
            defaults: { src: '' }
```

## Front-end

Rendered markup: `.cb-kit-image` — wraps a `<figure>` when a caption is present. Style it by overriding the `--cb-kit-*` custom properties (see [the kit stylesheet](../index.md#front-stylesheet-required)).

## Notes

- Picking `size: custom` reveals `customWidth` / `customHeight` (with a `customHeightAuto` toggle) via conditional fields.
- A fixed custom height can differ on tablet (`customHeightTablet`, ≤ 768px) and mobile (`customHeightMobile`, ≤ 540px); blank inherits the wider screen. The heights then travel as `--cb-kit-img-h`, `-t` and `-m` on `.cb-kit-image__img--vp-height`.
- With a link, `newTab` opens it in a new tab (`target="_blank" rel="noopener noreferrer"`).
- Requires [file storage](../../guide/host-services.md#file-storage) to be configured for uploads to work. The field accepts a picked *or* dropped file.
- The stored source is resolved through [`ImageUrlResolverInterface`](../../guide/host-services.md#imageurlresolverinterface-responsive-images), which the display width (sm=400, md=800, lg=1200, or the custom width) is handed to. With no resolver wired the source renders as-is; wire one and this block emits `srcset`/`sizes`.
- Opts into preview hot-reload — the upload JS is in the sidebar, not the view.
- The image file is translatable: with `klehm/content-blocks-i18n`, a language can [replace it](../../guide/translation.md#localized-images-and-videos), and it stays shared until then.

---

_The configuration tables above are generated from `content-blocks-kit:blocks --format=json`, read straight from the block's code — they never go stale._
