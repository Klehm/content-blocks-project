---
title: Icon block
---

# `icon` — Icon

> A single icon from the shipped icon set, in a palette color.

![The icon block, rendered](/screenshots/kit/icon.webp){.cb-kit-shot}

Renders one icon from the kit's **self-contained icon set** (no external icon library needed). Size and color (from the palette) are configurable.

## When to use

Accents next to headings, feature bullets, inline glyphs.

## Configuration

Configure under `content_blocks_kit.blocks.icon` (see [Configuring blocks](../configuration.md) for how the levers combine).

#### Options

Block-level knobs, set under `options:`.

| Option | Default |
| --- | --- |
| `custom_svg` | `false` |

#### Choice fields

Selectable values. Restrict or reorder them per host with `choices:` (the default is shown in **bold**).

| Field | Values |
| --- | --- |
| `name` | **`star`**, `heart`, `check`, `check-circle`, `info`, `help`, `warning`, `lightbulb`, `phone`, `mail`, `map-pin`, `calendar`, `clock`, `user`, `settings`, `thumbs-up`, `gift`, `shield`, `zap`, `globe`, `camera`, `arrow-right`, `quote` |
| `align` | `start`, **`center`**, `end` |

#### Default data

Initial values for a new block. Override per host with `defaults:`.

| Field | Default |
| --- | --- |
| `name` | `star` |
| `color` | `''` |
| `size` | `48` |
| `align` | `center` |

#### Example

```yaml
# config/packages/content_blocks_kit.yaml
content_blocks_kit:
    blocks:
        icon:
            options: { custom_svg: false }
            choices: { name: [star, heart] }   # restrict / reorder the picker
            defaults: { name: star }
```

## Front-end

Rendered markup: `.cb-kit-icon` (inline SVG from the shipped `IconSet`). Style it by overriding the `--cb-kit-*` custom properties (see [the kit stylesheet](../index.md#front-stylesheet-required)).

## Notes

- `color` draws from `content_blocks.palette`. The icon list is large — run `content-blocks-kit:blocks icon` to see the full set.
- **`custom_svg: true`** adds a *Custom (SVG file)* choice: the editor uploads an SVG, drawn in the block's color like the shipped icons. It is off by default, and also needs `image/svg+xml` in `content_blocks.upload.allowed_mime_types` (your list replaces the default one, so repeat the other types). Read [File upload](../../guide/security.md#file-upload) first.
- An uploaded SVG is drawn in **one color**: dark areas are filled, white areas become holes. Use the `image` block for a multicolor logo. A file is refused when it uses a style sheet (export with presentation attributes), text, images or `<use>` (convert to paths), or is over 100 KB. Clipping paths and masks in the file are ignored.
- Once `custom_svg` is switched off again, blocks already using a file keep it. Copying and pasting one falls back to the default icon.

---

_The configuration tables above are generated from `content-blocks-kit:blocks --format=json`, read straight from the block's code — they never go stale._
