---
title: Gallery block
---

# `gallery` — Gallery

> A set of images as a responsive grid or an arrow slider.

![The gallery block, rendered](/screenshots/kit/gallery.webp){.cb-kit-shot}

Renders a collection of images either as a **grid** (column count is configurable) or as a **slider** with prev/next arrows. Shared controls: object-fit and rounded corners. The `max_columns` **option** caps how many columns the editor can choose.

## When to use

Portfolios, product shots, logo walls, before/after strips.

## Configuration

Configure under `content_blocks_kit.blocks.gallery` (see [Configuring blocks](../configuration.md) for how the levers combine).

#### Options

Block-level knobs, set under `options:`.

| Option | Default |
| --- | --- |
| `max_columns` | `6` |

#### Choice fields

Selectable values. Restrict or reorder them per host with `choices:` (the default is shown in **bold**).

| Field | Values |
| --- | --- |
| `layout` | **`grid`**, `slider` |
| `columns` | `1`, `2`, **`3`**, `4`, `5`, `6` |
| `fit` | **`cover`**, `contain` |

#### Default data

Initial values for a new block. Override per host with `defaults:`.

| Field | Default |
| --- | --- |
| `layout` | `grid` |
| `columns` | `3` |
| `fit` | `cover` |
| `borderRadius` | `{"desktop":{"linked":true}}` |
| `items` | `[{"src":"","alt":"","caption":"","url":"","newTab":false}]` |

#### Example

```yaml
# config/packages/content_blocks_kit.yaml
content_blocks_kit:
    blocks:
        gallery:
            options: { max_columns: 6 }
            choices: { layout: [grid, slider] }   # restrict / reorder the picker
            defaults: { layout: grid }
```

## Front-end

Rendered markup: `.cb-kit-gallery` (grid) / `.cb-kit-gallery--slider` (slider). Style it by overriding the `--cb-kit-*` custom properties (see [the kit stylesheet](../index.md#front-stylesheet-required)).

::: tip Requires a Stimulus controller
Enable `cb-gallery` under `@klehm/content-blocks-kit` in your host `assets/controllers.json`.
:::

## Notes

- The `cb-gallery` controller is only needed for the **slider** layout; a pure grid is CSS-only.
- Use the `max_columns` option to restrict the `columns` choice list for a given host.
- One column is one picture per row, or per view in the slider: a single framed image between the two arrows, each arrow moving one picture. A one-column grid stays one column on a phone (`cb-kit-gallery--cols-1`), where wider grids drop to two.
- Each linked image may open in a new tab (`newTab` on the entry).
- Item sources are resolved through [`ImageUrlResolverInterface`](../../guide/host-services.md#imageurlresolverinterface-responsive-images). A cell is fluid, so no display width is passed and a resolver returning candidates owns `sizes` itself.

---

_The configuration tables above are generated from `content-blocks-kit:blocks --format=json`, read straight from the block's code — they never go stale._
