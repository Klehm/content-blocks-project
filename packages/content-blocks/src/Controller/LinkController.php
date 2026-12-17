<?php

declare(strict_types=1);

namespace ContentBlocks\Controller;

use ContentBlocks\Entity\ContentArea;
use ContentBlocks\Link\LinkContext;
use ContentBlocks\Link\LinkProviderRegistry;
use ContentBlocks\Link\LinkReference;
use ContentBlocks\Link\LinkSuggestion;
use ContentBlocks\Rendering\RenderMode;
use ContentBlocks\Security\AccessCheckerInterface;
use ContentBlocks\Security\ContentBlocksAccessDeniedException;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * What a link field suggests, grouped by provider.
 *
 * @see docs/internals/links.md#the-field
 *
 * @internal the route is the contract, not this class
 */
final class LinkController
{
    public const LIMIT = 10;
    public const MAX_LIMIT = 50;
    private const MAX_QUERY = 200;

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly AccessCheckerInterface $accessChecker,
        private readonly LinkProviderRegistry $providers,
        private readonly ?TranslatorInterface $translator = null,
        private readonly ?LoggerInterface $logger = null,
    ) {
    }

    #[Route(
        '/area/{id}/links',
        name: 'content_blocks_link_suggestions',
        methods: ['GET'],
        requirements: ['id' => '\d+'],
    )]
    public function suggestions(int $id, Request $request): JsonResponse
    {
        $area = $this->em->find(ContentArea::class, $id);
        if (!$area) {
            return new JsonResponse(['error' => 'ContentArea not found'], Response::HTTP_NOT_FOUND);
        }
        if (!$this->accessChecker->canEdit($area)) {
            throw new ContentBlocksAccessDeniedException();
        }

        $query = $request->query->get('q');
        $query = mb_substr(trim(\is_string($query) ? $query : ''), 0, self::MAX_QUERY);
        $only = $request->query->get('provider');
        // A rich-text link dialog has no search box: it asks for a longer list.
        $limit = max(1, min(self::MAX_LIMIT, $request->query->getInt('limit', self::LIMIT)));
        $context = new LinkContext(RenderMode::PREVIEW, $request->getLocale(), $area);

        $groups = [];
        foreach ($this->providers->all() as $key => $provider) {
            if (\is_string($only) && $only !== '' && $only !== $key) {
                continue;
            }
            try {
                $suggestions = \array_slice($provider->search($query, $context, $limit), 0, $limit);
            } catch (\Throwable $e) {
                $this->logger?->error('Link provider "{provider}" search failed: {message}', [
                    'provider' => $key,
                    'message' => $e->getMessage(),
                    'exception' => $e,
                ]);
                continue;
            }

            $items = [];
            foreach ($suggestions as $suggestion) {
                if ($suggestion instanceof LinkSuggestion && $suggestion->id !== '') {
                    $items[] = [
                        'token' => LinkReference::create($key, $suggestion->id)->token(),
                        'label' => $suggestion->label,
                        'hint' => $suggestion->hint,
                    ];
                }
            }
            if ($items !== []) {
                $groups[] = ['key' => $key, 'label' => $this->label($provider->getLabel()), 'items' => $items];
            }
        }

        return new JsonResponse(['groups' => $groups]);
    }

    private function label(string|TranslatableInterface $label): string
    {
        if (\is_string($label)) {
            return $label;
        }

        return $this->translator !== null ? $label->trans($this->translator)
            : ($label instanceof \Stringable ? (string) $label : '');
    }
}
