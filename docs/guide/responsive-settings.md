# Settings per viewport

A block or section setting can take a value per viewport: desktop, tablet (≤ 768 px) and mobile (≤ 540 px). Three pieces cover it end to end: a form type that edits it, a PHP reader, and Twig functions that turn it into CSS. Your block only writes the CSS rule.

## In the form: `ResponsiveType`

`ResponsiveType` wraps any field, once per viewport, under the sidebar's desktop / tablet / mobile switcher:

```php
use ContentBlocks\Form\Type\ResponsiveType;

$builder->add('width', ResponsiveType::class, [
    'label' => 'Width',
    'entry_type' => ChoiceType::class,
    'entry_options' => [
        'choices' => ['Text width' => 'auto', 'Full width' => 'full'],
        'constraints' => [new Assert\Choice(['auto', 'full'])],
    ],
]);
```

It stores `{"desktop": …, "tablet": …, "mobile": …}`.

| Option | Default | |
|---|---|---|
| `entry_type` | required | The field repeated per viewport: `ChoiceType`, `IntegerType`, `CheckboxType`, your own type. |
| `entry_options` | `[]` | Its options, shared by the three. Constraints go here. |
| `viewport_options` | `[]` | Per viewport, merged over `entry_options`: `['desktop' => ['attr' => ['placeholder' => '3']]]`. |
| `inherit` | `true` | A blank tablet or mobile value takes the viewport above. |

With `inherit`, a choice below desktop offers *Same as above* (its empty value), and a checkbox below desktop becomes a three-way select (*Same as above* / *Yes* / *No*): a checkbox cannot say "as above".

**Moving an existing setting to viewports needs no migration.** A plain value already stored (`true`, `335`) opens as the desktop's, and with `inherit` it holds for every viewport, as it did before. The setting keeps its key; only its shape changes on the next save.

## In PHP: `Responsive::resolve()`

```php
use ContentBlocks\Responsive\Responsive;

$width = Responsive::resolve(
    $data['width'] ?? null,
    static fn (mixed $v): ?string => \in_array($v, ['auto', 'full'], true) ? $v : null,
    'auto',
);
// ['desktop' => 'auto', 'tablet' => 'auto', 'mobile' => 'full']
```

It returns the three values, completed from the viewport above. The second argument normalizes a stored value of unknown age; whatever it maps to `null` counts as blank. The third is the desktop's default. Pass `inherit: false` to leave a blank viewport `null` instead.

## In the view

| Twig | Gives |
|---|---|
| `cb_responsive(value, default)` | the resolved array, as above |
| `cb_responsive_classes('my-btn--w', value, 'auto')` | `my-btn--w-d-auto my-btn--w-t-auto my-btn--w-m-full` |
| `cb_responsive_vars('--my-h', value, 'px')` | `--my-h-d: 335px; --my-h-t: 335px; --my-h-m: 220px` |

Inheritance is already resolved, so the CSS writes one rule per range, with no fallback chain. Use the package's ranges, disjoint so a rule never has to undo another:

```css
@media (width > 768px)                { .my-btn--w-d-full { width: 100%; } }
@media (540px < width <= 768px)       { .my-btn--w-t-full { width: 100%; } }
@media (width <= 540px)               { .my-btn--w-m-full { width: 100%; } }

.my-image { height: var(--my-h-d); }
@media (width <= 768px) { .my-image { height: var(--my-h-t); } }
@media (width <= 540px) { .my-image { height: var(--my-h-m); } }
```

A value that could end the CSS rule is left out (a variable takes numbers, `#hex`, `%` and plain words; a class takes letters, digits, `-` and `_`; `true` / `false` read `on` / `off`).

The core's own `SliderPerViewType` (slides per view, columns per row) and `ResponsiveLengthType` (the gap) are built on `ResponsiveType`.
