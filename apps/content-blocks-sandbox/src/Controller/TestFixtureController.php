<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Page;
use ContentBlocks\Entity\Block;
use ContentBlocks\Entity\SectionTemplate;
use ContentBlocks\Rendering\Cache\RenderCacheTags;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Fixture endpoints for the Playwright suite. This sandbox *is* the browser-test
 * fixture (see the package's playwright.config.js), and some states cannot be
 * reached through the UI at all: a section template referencing a block type
 * that does not exist here can only be written directly, since the library's own
 * save endpoint snapshots real, registered blocks.
 *
 * Guarded on kernel.debug so it never exists in a production build, and kept out
 * of the package — this is app-side test scaffolding, not a feature.
 */
final class TestFixtureController
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        #[Autowire('%kernel.debug%')]
        private readonly bool $debug,
        private readonly RenderCacheTags $cacheTags,
    ) {
    }

    /**
     * Writes a section template with an arbitrary payload, so a spec can stage
     * a library entry whose blocks (or envelope format) this build cannot use.
     */
    #[Route('/test-fixtures/section-template', name: 'app_test_fixture_section_template', methods: ['POST'])]
    public function sectionTemplate(Request $request): JsonResponse
    {
        if (!$this->debug) {
            return new JsonResponse(['error' => 'Not available'], Response::HTTP_NOT_FOUND);
        }

        $body = json_decode($request->getContent(), true);
        if (!is_array($body) || !is_string($body['name'] ?? null) || !is_array($body['payload'] ?? null)) {
            return new JsonResponse(['error' => 'Expected {name, payload, blockTypes}'], Response::HTTP_BAD_REQUEST);
        }

        $template = (new SectionTemplate())
            ->setName($body['name'])
            ->setPayload($body['payload'])
            ->setBlockTypes(array_values(array_filter(
                (array) ($body['blockTypes'] ?? []),
                is_string(...),
            )))
            // Explicit so a spec can stage a snapshot from an older schema
            // generation; omit it for "predates versioning".
            ->setContentVersion(is_int($body['contentVersion'] ?? null) ? $body['contentVersion'] : null);

        $this->em->persist($template);
        $this->em->flush();

        return new JsonResponse(['id' => $template->getId()]);
    }

    /**
     * Writes a block's published data without a Publish, as a host script or
     * migration would: what the render cache does not see until the next one.
     */
    #[Route('/test-fixtures/block/{id}/published-data', name: 'app_test_fixture_published_data', methods: ['POST'])]
    public function publishedData(int $id, Request $request): JsonResponse
    {
        if (!$this->debug) {
            return new JsonResponse(['error' => 'Not available'], Response::HTTP_NOT_FOUND);
        }

        $block = $this->em->find(Block::class, $id);
        $data = json_decode($request->getContent(), true);
        if ($block === null || !is_array($data)) {
            return new JsonResponse(['error' => 'Expected a block id and its data'], Response::HTTP_BAD_REQUEST);
        }

        $block->setPublishedData($data);
        $this->em->flush();

        return new JsonResponse(['id' => $id]);
    }

    /**
     * Invalidates a render cache tag, as a host's sync job would after the
     * data a block shows changed outside the builder.
     */
    #[Route('/test-fixtures/render-cache/invalidate/{tag}', name: 'app_test_fixture_invalidate_tag', methods: ['POST'])]
    public function invalidateTag(string $tag): JsonResponse
    {
        if (!$this->debug) {
            return new JsonResponse(['error' => 'Not available'], Response::HTTP_NOT_FOUND);
        }

        return new JsonResponse(['invalidated' => $this->cacheTags->invalidate($tag)]);
    }

    /**
     * Renames a page, as a host's admin would: the slug listener frees the
     * cached pages linking to it.
     */
    #[Route('/test-fixtures/page/{id}/slug', name: 'app_test_fixture_page_slug', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function renamePage(int $id, Request $request): JsonResponse
    {
        if (!$this->debug) {
            return new JsonResponse(['error' => 'Not available'], Response::HTTP_NOT_FOUND);
        }
        $page = $this->em->find(Page::class, $id);
        $slug = json_decode($request->getContent(), true)['slug'] ?? null;
        if ($page === null || !\is_string($slug) || preg_match('/^[a-z0-9-]+$/', $slug) !== 1) {
            return new JsonResponse(['error' => 'Bad request'], Response::HTTP_BAD_REQUEST);
        }
        $page->setSlug($slug);
        $this->em->flush();

        return new JsonResponse(['slug' => $slug]);
    }

    /**
     * A real, always-present image at a stable URL.
     *
     * The section-library thumbnail renders a stored picture as an `<img>` and
     * falls back to a labelled tile when the file is gone — so a spec asserting
     * the *picture* path needs a source that genuinely resolves. Uploads live
     * under a gitignored directory, which makes them unavailable on a fresh
     * clone; a route can't go missing.
     *
     * Deliberately extension-less. Playwright's webServer runs PHP's built-in
     * server with no router script, and that server treats any path ending in a
     * known static extension as a file on disk — `/…/pixel.png` would 404
     * without ever reaching Symfony. The browser reads the Content-Type header,
     * not the URL, so an `<img>` is perfectly happy with this.
     */
    #[Route('/test-fixtures/pixel', name: 'app_test_fixture_pixel', methods: ['GET'])]
    public function pixel(): Response
    {
        if (!$this->debug) {
            return new Response('Not available', Response::HTTP_NOT_FOUND);
        }

        // 1×1 transparent PNG.
        $png = base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk'
            . 'YPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==',
            true,
        );

        return new Response($png, Response::HTTP_OK, ['Content-Type' => 'image/png']);
    }
}
