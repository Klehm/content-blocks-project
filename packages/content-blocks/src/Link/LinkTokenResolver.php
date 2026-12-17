<?php

declare(strict_types=1);

namespace ContentBlocks\Link;

use ContentBlocks\Entity\Block;
use ContentBlocks\Entity\ContentArea;
use ContentBlocks\Rendering\BlockDataResolverInterface;
use ContentBlocks\Rendering\Cache\RenderCacheTags;
use ContentBlocks\Rendering\RenderContext;
use ContentBlocks\Rendering\RenderMode;
use Doctrine\Common\Collections\AbstractLazyCollection;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Writes the URL in place of each reference of the payload, last in the chain
 * so it reads the token the locale's translation holds. '' when unresolved.
 *
 * @see docs/internals/links.md#resolved-at-render
 */
final class LinkTokenResolver implements BlockDataResolverInterface
{
    public const PRIORITY = -256;

    public function __construct(
        private readonly LinkResolver $resolver,
        private readonly ?RenderCacheTags $cacheTags = null,
        private readonly ?RequestStack $requestStack = null,
    ) {
    }

    public function resolve(Block $block, RenderContext $context, array $data): array
    {
        $references = LinkTokens::collect($data);
        if ($references === []) {
            return $data;
        }

        $mode = $context->mode ?? RenderMode::PUBLIC;
        $area = $block->getColumn()?->getSection()?->getContentArea();
        $linkContext = new LinkContext(
            $mode,
            $context->locale ?? $this->requestStack?->getCurrentRequest()?->getLocale(),
            $area,
        );

        if ($area?->getId() !== null) {
            $this->resolver->warm(
                'area:' . $area->getId(),
                static fn (): array => self::areaReferences($area, $mode),
                $linkContext,
            );
        }
        $resolved = $this->resolver->resolve($references, $linkContext);

        foreach ($references as $reference) {
            // Unresolved too: a target created later must free this render.
            $this->cacheTags?->add(
                LinkCacheTags::for($reference->provider, $reference->id),
                ...$resolved[$reference->key()]->cacheTags ?? [],
            );
        }

        return LinkTokens::replace($data, static function (LinkReference $reference) use ($resolved): ?string {
            $link = $resolved[$reference->key()] ?? null;

            return $link === null ? null : $reference->url($link->url);
        });
    }

    /**
     * Only what is loaded already: warming must not load a page's blocks.
     *
     * @return list<LinkReference>
     */
    private static function areaReferences(ContentArea $area, RenderMode $mode): array
    {
        $references = [];
        foreach (self::loaded($area->getSections()) as $section) {
            foreach (self::loaded($section->getColumns()) as $column) {
                foreach (self::loaded($column->getBlocks()) as $block) {
                    $data = $mode === RenderMode::PREVIEW
                        ? ($block->getDraftData() ?? $block->getPublishedData())
                        : $block->getPublishedData();
                    if (\is_array($data)) {
                        array_push($references, ...LinkTokens::collect($data));
                    }
                }
            }
        }

        return $references;
    }

    /**
     * @template T
     *
     * @param iterable<T> $collection
     *
     * @return iterable<T>
     */
    private static function loaded(iterable $collection): iterable
    {
        return $collection instanceof AbstractLazyCollection && !$collection->isInitialized()
            ? []
            : $collection;
    }
}
