<?php

declare(strict_types=1);

namespace ContentBlocks\Link;

use ContentBlocks\Entity\ContentArea;
use ContentBlocks\Preview\ContentAreaUrlResolverInterface;
use ContentBlocks\Rendering\Cache\RenderCacheTags;
use ContentBlocks\Replace\ContentAreaProviderInterface;
use ContentBlocks\Replace\DefaultContentAreaProvider;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Links to other content areas, through the seams *Insert content* and the
 * preview already use. Opt-in: `content_blocks.links.areas`.
 *
 * @see docs/guide/links.md#links-to-other-areas
 */
final class AreaLinkProvider implements LinkProviderInterface
{
    public const KEY = 'area';

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly ContentAreaProviderInterface $areas,
        private readonly ContentAreaUrlResolverInterface $urls,
        private readonly ?TranslatorInterface $translator = null,
    ) {
    }

    public function getKey(): string
    {
        return self::KEY;
    }

    public function getLabel(): string
    {
        return $this->translator?->trans('cb.link.provider.area', [], 'content_blocks') ?? 'Content areas';
    }

    public function search(string $query, LinkContext $context, int $limit): array
    {
        // The default provider matches ids only: it would list any area.
        if ($query !== '' && !ctype_digit($query) && $this->areas instanceof DefaultContentAreaProvider) {
            return [];
        }
        $qb = $this->areas->createQueryBuilder($query === '' ? null : $query);
        $alias = $qb->getRootAliases()[0] ?? 'a';
        $qb->orderBy($alias . '.updatedAt', 'DESC')
            ->addOrderBy($alias . '.id', 'DESC')
            ->setMaxResults($limit);

        $suggestions = [];
        /** @var list<ContentArea> $rows */
        $rows = $qb->getQuery()->getResult();
        foreach ($rows as $area) {
            $url = $this->url($area);
            if ($url !== null) {
                $suggestions[] = new LinkSuggestion((string) $area->getId(), $this->areas->getLabel($area), $url);
            }
        }

        return $suggestions;
    }

    public function resolveMany(array $ids, LinkContext $context): array
    {
        $numeric = array_values(array_filter($ids, static fn (string $id): bool => ctype_digit($id)));
        if ($numeric === []) {
            return [];
        }

        $links = [];
        foreach ($this->em->getRepository(ContentArea::class)->findBy(['id' => array_map('intval', $numeric)]) as $area) {
            $url = $this->url($area);
            if ($url !== null) {
                $links[(string) $area->getId()] = new ResolvedLink(
                    $url,
                    $this->areas->getLabel($area),
                    [RenderCacheTags::area($area)],
                );
            }
        }

        return $links;
    }

    // The default resolver throws, and so may a host's for an orphan area.
    private function url(ContentArea $area): ?string
    {
        try {
            return $this->urls->resolve($area);
        } catch (\Throwable) {
            return null;
        }
    }
}
