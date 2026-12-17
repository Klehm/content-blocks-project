<?php

declare(strict_types=1);

namespace App\ContentBlocks\Link;

use App\Entity\Page;
use ContentBlocks\Link\LinkContext;
use ContentBlocks\Link\LinkProviderInterface;
use ContentBlocks\Link\LinkSuggestion;
use ContentBlocks\Link\ResolvedLink;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * The sandbox's pages as link targets, on their slug URL (`/p/{slug}`), so a
 * renamed slug shows what a stored reference buys over a typed URL.
 * Pinned by e2e/link-references.spec.js.
 */
final class PageLinkProvider implements LinkProviderInterface
{
    private const TARGET_LOCALES = ['en', 'de', 'es'];

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly UrlGeneratorInterface $urls,
    ) {
    }

    public function getKey(): string
    {
        return 'page';
    }

    public function getLabel(): string
    {
        return 'Pages';
    }

    public function search(string $query, LinkContext $context, int $limit): array
    {
        $qb = $this->em->getRepository(Page::class)->createQueryBuilder('p')
            ->orderBy('p.updatedAt', 'DESC')
            ->addOrderBy('p.id', 'DESC')
            ->setMaxResults($limit);
        if ($query !== '') {
            $qb->andWhere('LOWER(p.title) LIKE :q OR LOWER(p.slug) LIKE :q')
                ->setParameter('q', '%' . addcslashes(mb_strtolower($query), '%_\\') . '%');
        }

        return array_map(
            fn (Page $page): LinkSuggestion => new LinkSuggestion(
                (string) $page->getId(),
                $page->getTitle(),
                $this->url($page, $context->locale),
            ),
            $qb->getQuery()->getResult(),
        );
    }

    public function resolveMany(array $ids, LinkContext $context): array
    {
        $ids = array_map('intval', array_filter($ids, 'ctype_digit'));
        if ($ids === []) {
            return [];
        }

        $links = [];
        foreach ($this->em->getRepository(Page::class)->findBy(['id' => $ids]) as $page) {
            $links[(string) $page->getId()] = new ResolvedLink(
                $this->url($page, $context->locale),
                $page->getTitle(),
            );
        }

        return $links;
    }

    private function url(Page $page, ?string $locale): string
    {
        return \in_array($locale, self::TARGET_LOCALES, true)
            ? $this->urls->generate('app_page_slug_localized', ['_locale' => $locale, 'slug' => $page->getSlug()])
            : $this->urls->generate('app_page_slug', ['slug' => $page->getSlug()]);
    }
}
