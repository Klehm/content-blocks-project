<?php

declare(strict_types=1);

namespace ContentBlocks\Rendering;

/**
 * What the render pipeline needs beyond the entity. Both properties optional;
 * null means "decide for me".
 *
 * @see docs/internals/rendering.md#why-the-pipeline-takes-a-context-object
 */
final class RenderContext
{
    public function __construct(
        public readonly ?RenderMode $mode = null,
        public readonly ?string $locale = null,
        /** @internal set by the render cache, which cuts uncached blocks out */
        public readonly bool $markUncached = false,
    ) {
    }

    /** Render published content only, optionally in a given locale. */
    public static function forPublic(?string $locale = null): self
    {
        return new self(RenderMode::PUBLIC, $locale);
    }

    /** Render draft content (the preview), optionally in a given locale. */
    public static function forPreview(?string $locale = null): self
    {
        return new self(RenderMode::PREVIEW, $locale);
    }

    /** Let the request decide the mode; pin the locale. */
    public static function forLocale(?string $locale): self
    {
        return new self(null, $locale);
    }

    /** For a template: `context.preview`. False while the mode is open. */
    public function isPreview(): bool
    {
        return $this->mode === RenderMode::PREVIEW;
    }

    /** For a template: `context.public`. False while the mode is open. */
    public function isPublic(): bool
    {
        return $this->mode === RenderMode::PUBLIC;
    }

    public function withMode(?RenderMode $mode): self
    {
        return new self($mode, $this->locale, $this->markUncached);
    }

    public function withLocale(?string $locale): self
    {
        return new self($this->mode, $locale, $this->markUncached);
    }

    /** @internal for the render cache */
    public function withUncachedMarkers(): self
    {
        return new self($this->mode, $this->locale, true);
    }
}
