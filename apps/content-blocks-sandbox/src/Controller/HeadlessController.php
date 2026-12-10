<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Page;
use ContentBlocks\Headless\ContentAreaNormalizerInterface;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

/**
 * A page's content as JSON, the runnable demo of docs/guide/headless.md.
 *
 * The route is the host's, not the package's: only the host knows whether a
 * page may be read at all (here every page is public). `?cb_preview=1` gives
 * an editor the draft, by the same rule as the HTML page; `{_locale}` the
 * translation, by routing alone. The public JSON carries an ETag from the
 * area's published revision: the recipe of docs/guide/caching.md.
 */
final class HeadlessController
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly ContentAreaNormalizerInterface $normalizer,
    ) {
    }

    #[Route('/api/page/{id}', name: 'app_page_api', requirements: ['id' => '\d+'])]
    #[Route(
        '/{_locale}/api/page/{id}',
        name: 'app_page_api_localized',
        requirements: ['id' => '\d+', '_locale' => 'en|de|es'],
    )]
    public function page(int $id, Request $request): JsonResponse
    {
        $area = $this->em->find(Page::class, $id)?->getContentArea();

        if ($area === null) {
            return new JsonResponse(['error' => 'not_found'], 404);
        }

        $response = new JsonResponse();
        // The draft an editor previews changes without a Publish: never cached.
        if (!$request->query->has('cb_preview') && $area->getPublishedAt() !== null) {
            $response->setEtag(sprintf(
                'area-%d-r%d-%s',
                $area->getId(),
                $area->getPublishedRevision(),
                $request->getLocale(),
            ));
            $response->setLastModified($area->getPublishedAt());
            if ($response->isNotModified($request)) {
                return $response;
            }
        }

        return $response->setJson($this->normalizer->toJson($area));
    }
}
