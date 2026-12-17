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
 * The sandbox's pages as link targets, offered in CKEditor's link dialog.
 * Pinned by e2e-encore/rich-text-ckeditor.spec.js.
 */
final class PageLinkProvider implements LinkProviderInterface
{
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
            ->orderBy('p.id', 'DESC')
            ->setMaxResults($limit);
        if ($query !== '') {
            $qb->andWhere('LOWER(p.title) LIKE :q')
                ->setParameter('q', '%' . addcslashes(mb_strtolower($query), '%_\\') . '%');
        }

        return array_map(
            static fn (Page $page): LinkSuggestion => new LinkSuggestion((string) $page->getId(), $page->getTitle()),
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
                $this->urls->generate('app_page_show', ['id' => $page->getId()]),
                $page->getTitle(),
            );
        }

        return $links;
    }
}
