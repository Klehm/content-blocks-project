<?php

declare(strict_types=1);

namespace ContentBlocks\Kit\Icon;

/**
 * Rebuilds an untrusted SVG from a whitelist of shapes and attributes, as a
 * luminance mask over a `currentColor` rectangle. Copies nothing verbatim.
 *
 * @see docs/internals/kit.md#an-uploaded-icon-is-a-mask
 *
 * @phpstan-type Paint array{float, float}|null
 * @phpstan-type Inherited array{
 *     fill: Paint,
 *     stroke: Paint,
 *     fill-opacity: string,
 *     stroke-opacity: string,
 *     visibility: string,
 * }
 * @phpstan-type Node array{
 *     name: string,
 *     attributes: array<string, string|Paint>,
 *     children: list<array<string, mixed>>,
 * }
 */
final class SvgIconNormalizer
{
    /** Part of the cache key: bump it whenever the output changes. */
    public const VERSION = 1;

    public const ID_PLACEHOLDER = '__CB_KIT_ICON_ID__';

    /** Inlined in every page showing the icon, hence the cap. */
    public const MAX_BYTES = 100 * 1024;

    private const SVG_NAMESPACE = 'http://www.w3.org/2000/svg';

    /** `a` and `switch` only wrap what they hold, so they become a `g`. */
    private const GROUPS = ['g', 'a', 'switch'];

    private const SHAPES = ['path', 'rect', 'circle', 'ellipse', 'line', 'polyline', 'polygon'];

    /** They draw something this class cannot: refused, never dropped. */
    private const UNSUPPORTED = ['use', 'text', 'image', 'svg'];

    private const GEOMETRY = [
        'd', 'x', 'y', 'width', 'height', 'rx', 'ry', 'cx', 'cy', 'r',
        'x1', 'y1', 'x2', 'y2', 'points', 'transform',
    ];

    private const PRESENTATION = [
        'stroke-width', 'stroke-linecap', 'stroke-linejoin', 'stroke-miterlimit',
        'stroke-dasharray', 'stroke-dashoffset', 'fill-rule', 'opacity',
        'fill-opacity', 'stroke-opacity', 'vector-effect', 'paint-order',
    ];

    private const PAINTS = ['fill', 'stroke'];

    private const INK = [0.0, 1.0];

    /**
     * @return string the SVG, its mask id being {@see ID_PLACEHOLDER}
     *
     * @throws InvalidSvgIconException
     */
    public function normalize(string $svg): string
    {
        if (\strlen($svg) > self::MAX_BYTES) {
            throw new InvalidSvgIconException(InvalidSvgIconException::TOO_LARGE, 'The SVG is too large for an icon.');
        }

        $root = $this->parse($svg);
        $box = $this->viewBox($root);

        $inks = [];
        $drawing = $this->node($root, 'g', [
            'fill' => self::INK,
            'stroke' => null,
            'fill-opacity' => '1',
            'stroke-opacity' => '1',
            'visibility' => 'visible',
        ], $inks);
        if ($drawing === null || $inks === []) {
            throw new InvalidSvgIconException(InvalidSvgIconException::EMPTY, 'The SVG has no drawing to show.');
        }
        // A mask's own default fill would be black, i.e. transparent.
        $drawing['attributes'] += ['fill' => self::INK];

        $rect = vsprintf('x="%s" y="%s" width="%s" height="%s"', $box);
        $out = sprintf(
            '<svg xmlns="%s" viewBox="%s" aria-hidden="true" focusable="false">'
            . '<mask id="%s" maskUnits="userSpaceOnUse" %s>%s</mask>'
            . '<rect %4$s fill="currentColor" mask="url(#%3$s)"></rect></svg>',
            self::SVG_NAMESPACE,
            implode(' ', $box),
            self::ID_PLACEHOLDER,
            $rect,
            $this->serialize($drawing, min($inks)),
        );

        // Entities in an attribute can expand well past the file's own size.
        if (\strlen($out) > 2 * self::MAX_BYTES) {
            throw new InvalidSvgIconException(InvalidSvgIconException::TOO_LARGE, 'The SVG is too large for an icon.');
        }

        return $out;
    }

    private function parse(string $svg): \DOMElement
    {
        $document = new \DOMDocument();
        $loaded = false;
        // loadXML('') throws a ValueError.
        if ($svg !== '') {
            $previous = libxml_use_internal_errors(true);
            // Never LIBXML_NOENT: it would substitute external entities.
            $loaded = $document->loadXML($svg, \LIBXML_NONET);
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }

        $root = $document->documentElement;
        if (!$loaded || $root === null || !self::isSvg($root) || $root->localName !== 'svg') {
            throw new InvalidSvgIconException(InvalidSvgIconException::INVALID, 'The file is not an SVG document.');
        }

        foreach ($document->getElementsByTagNameNS('*', 'style') as $style) {
            if (trim($style->textContent) !== '') {
                throw new InvalidSvgIconException(InvalidSvgIconException::STYLESHEET, 'The SVG has a style sheet.');
            }
        }

        return $root;
    }

    private static function isSvg(\DOMElement $element): bool
    {
        return \in_array($element->namespaceURI, [null, '', self::SVG_NAMESPACE], true);
    }

    /** @return array{float, float, float, float} */
    private function viewBox(\DOMElement $root): array
    {
        $parts = preg_split('/[\s,]+/', trim($root->getAttribute('viewBox'))) ?: [];
        if (\count($parts) === 4 && array_filter($parts, is_numeric(...)) === $parts) {
            $box = array_map(floatval(...), $parts);
        } else {
            $box = [0.0, 0.0, self::length($root, 'width'), self::length($root, 'height')];
        }

        if (array_filter($box, is_finite(...)) !== $box || $box[2] <= 0 || $box[3] <= 0) {
            throw new InvalidSvgIconException(InvalidSvgIconException::INVALID, 'The SVG has no usable viewBox or size.');
        }

        return $box;
    }

    private static function length(\DOMElement $root, string $name): float
    {
        return preg_match('/^\s*(\d*\.?\d+)(px)?\s*$/', $root->getAttribute($name), $m) === 1 ? (float) $m[1] : 0.0;
    }

    /**
     * One element and what it holds, or null when it draws nothing.
     *
     * @param Inherited   $inherited
     * @param list<float> $inks      luminance of each paint used, by reference
     *
     * @return Node|null
     */
    private function node(\DOMElement $element, string $name, array $inherited, array &$inks): ?array
    {
        $declared = self::declarations($element);
        if (($declared['display'] ?? '') === 'none' || self::isZero($declared['opacity'] ?? '1')) {
            return null;
        }

        $attributes = [];
        if ($name !== 'g' || $element->localName !== 'svg') {
            foreach (self::GEOMETRY as $key) {
                if ($element->hasAttribute($key)) {
                    $attributes[$key] = trim($element->getAttribute($key));
                }
            }
        }
        $attributes += array_intersect_key($declared, array_flip(self::PRESENTATION));
        $attributes = array_filter(
            $attributes,
            static fn (string $value): bool => preg_match('/^[\w\s.,+\-%()]++$/D', $value) === 1
                && stripos($value, 'url(') === false,
        );

        foreach (self::PAINTS as $key) {
            if (isset($declared[$key])) {
                $attributes[$key] = $inherited[$key] = self::paint($declared[$key]);
            }
        }
        foreach (['fill-opacity', 'stroke-opacity', 'visibility'] as $key) {
            $inherited[$key] = $declared[$key] ?? $inherited[$key];
        }

        if (\in_array($name, self::SHAPES, true)) {
            return $this->draws($name, $inherited, $inks)
                ? ['name' => $name, 'attributes' => $attributes, 'children' => []]
                : null;
        }

        $children = [];
        foreach ($element->childNodes as $child) {
            if (!$child instanceof \DOMElement || !self::isSvg($child)) {
                continue;
            }
            $childName = (string) $child->localName;
            if (\in_array($childName, self::UNSUPPORTED, true)) {
                if ((self::declarations($child)['display'] ?? '') === 'none') {
                    continue;
                }
                throw new InvalidSvgIconException(InvalidSvgIconException::UNSUPPORTED, "The SVG uses <$childName>.");
            }
            $isGroup = \in_array($childName, self::GROUPS, true);
            if (!$isGroup && !\in_array($childName, self::SHAPES, true)) {
                continue;
            }
            $node = $this->node($child, $isGroup ? 'g' : $childName, $inherited, $inks);
            if ($node !== null) {
                $children[] = $node;
            }
        }

        return $children === [] ? null : ['name' => $name, 'attributes' => $attributes, 'children' => $children];
    }

    /**
     * Whether a shape paints anything, noting the luminance of what it does.
     *
     * @param Inherited   $inherited
     * @param list<float> $inks
     */
    private function draws(string $shape, array $inherited, array &$inks): bool
    {
        if ($inherited['visibility'] !== 'visible') {
            return false;
        }

        $draws = false;
        foreach (self::PAINTS as $key) {
            $paint = $inherited[$key];
            if ($paint === null || self::isZero($inherited[$key . '-opacity']) || ($key === 'fill' && $shape === 'line')) {
                continue;
            }
            $inks[] = $paint[0];
            $draws = true;
        }

        return $draws;
    }

    private static function isZero(string $opacity): bool
    {
        return preg_match('/^\+?0*\.?0*%?$/', $opacity) === 1 && $opacity !== '';
    }

    /**
     * Presentation values of an element; as in CSS, `style` wins.
     *
     * @return array<string, string>
     */
    private static function declarations(\DOMElement $element): array
    {
        $known = [...self::PRESENTATION, ...self::PAINTS, 'display', 'visibility'];
        $out = [];
        foreach ($known as $name) {
            $out[$name] = trim($element->getAttribute($name));
        }
        foreach (explode(';', $element->getAttribute('style')) as $declaration) {
            [$name, $value] = explode(':', $declaration, 2) + ['', ''];
            $name = strtolower(trim($name));
            $value = trim((string) preg_replace('/!\s*important\s*$/i', '', $value));
            if ($value !== '' && \in_array($name, $known, true)) {
                $out[$name] = $value;
            }
        }

        return array_filter(
            $out,
            static fn (string $value): bool => $value !== '' && strtolower($value) !== 'inherit',
        );
    }

    /**
     * A colour as `[luminance, alpha]`, null for no paint. What cannot be
     * read (a gradient, `currentColor`, most names) counts as dark ink.
     *
     * @return Paint
     */
    private static function paint(string $color): ?array
    {
        $color = strtolower($color);
        if ($color === 'none' || $color === 'transparent') {
            return null;
        }
        if ($color === 'white') {
            return [1.0, 1.0];
        }

        $alpha = 1.0;
        if (preg_match('/^#([0-9a-f]{3,4}|[0-9a-f]{6}|[0-9a-f]{8})$/D', $color, $m) === 1) {
            $hex = \strlen($m[1]) < 6 ? (string) preg_replace('/./', '$0$0', $m[1]) : $m[1];
            $channels = array_map(static fn (string $pair): float => hexdec($pair) / 255, str_split($hex, 2));
            $alpha = $channels[3] ?? 1.0;
        } elseif (preg_match('/^rgba?\(([\d.%\s,\/]+)\)$/D', $color, $m) === 1) {
            $values = preg_split('/[\s,\/]+/', trim($m[1])) ?: [];
            if (\count($values) < 3) {
                return self::INK;
            }
            $channels = [];
            foreach (\array_slice($values, 0, 3) as $value) {
                $channels[] = min(1.0, (float) $value / (str_ends_with($value, '%') ? 100 : 255));
            }
            $last = $values[3] ?? '1';
            $alpha = min(1.0, (float) $last / (str_ends_with($last, '%') ? 100 : 1));
        } else {
            return self::INK;
        }

        if ($alpha <= 0.0) {
            return null;
        }

        return [.2126 * $channels[0] + .7152 * $channels[1] + .0722 * $channels[2], $alpha];
    }

    /** @param Node $node */
    private function serialize(array $node, float $darkest): string
    {
        $out = '<' . $node['name'];
        foreach ($node['attributes'] as $name => $value) {
            $value = \is_array($value) ? self::maskColor($value, $darkest) : $value ?? 'none';
            $out .= sprintf(' %s="%s"', $name, htmlspecialchars($value, \ENT_QUOTES | \ENT_XML1));
        }
        $out .= '>';
        foreach ($node['children'] as $child) {
            /** @var Node $child */
            $out .= $this->serialize($child, $darkest);
        }

        return $out . '</' . $node['name'] . '>';
    }

    /**
     * Dark ink to white (opaque), white to black (a hole). The scale starts at
     * the darkest ink, so a drawing made of light ink alone still shows.
     *
     * @param array{float, float} $paint
     */
    private static function maskColor(array $paint, float $darkest): string
    {
        [$luminance, $alpha] = $paint;
        $full = max(.15, $darkest);
        $hole = $full < .75 ? .85 : 1.0;
        $opacity = $luminance <= $full ? 1.0 : max(0.0, ($hole - $luminance) / ($hole - $full));
        $level = (int) round(255 * $opacity);

        return $alpha < 1.0
            ? sprintf('rgba(%1$d,%1$d,%1$d,%2$s)', $level, round($alpha, 3))
            : sprintf('#%1$02x%1$02x%1$02x', $level);
    }
}
