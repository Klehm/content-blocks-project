<?php

declare(strict_types=1);

namespace ContentBlocks\I18n\Controller;

use ContentBlocks\Entity\Block;
use ContentBlocks\Entity\Column;
use ContentBlocks\Entity\ContentArea;
use ContentBlocks\Entity\Section;
use ContentBlocks\I18n\Lifecycle\TranslationDrafts;
use ContentBlocks\I18n\Machine\MachineTranslator;
use ContentBlocks\I18n\Machine\TranslationProviderRegistry;
use ContentBlocks\I18n\Progress\TranslationInspector;
use ContentBlocks\Security\AccessCheckerInterface;
use ContentBlocks\Security\ContentBlocksAccessDeniedException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Machine translation at both scopes the editor asks for, batched into one
 * provider call each and written to the draft.
 *
 * @see docs/internals/i18n.md#machine-translation-is-a-seam
 */
final class MachineTranslationController
{
    private const CSRF_TOKEN_ID = 'content_blocks';

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly AccessCheckerInterface $accessChecker,
        private readonly MachineTranslator $translator,
        private readonly TranslationProviderRegistry $providers,
        private readonly TranslationInspector $inspector,
        private readonly TranslatorInterface $symfonyTranslator,
        private readonly CsrfTokenManagerInterface $csrfTokenManager,
        private readonly ?TranslationDrafts $drafts = null,
    ) {
    }

    /**
     * The providers wired on this installation, for the picker. Same token as
     * the writes: only a page that rendered the builder may ask.
     */
    #[Route('/providers', name: 'content_blocks_i18n_providers', methods: ['GET'])]
    public function providers(Request $request): JsonResponse
    {
        if ($csrf = $this->csrfFailureOrNull($request)) {
            return $csrf;
        }

        $out = [];

        foreach ($this->providers->all() as $name => $provider) {
            $label = $provider->getLabel();

            $out[] = [
                'name' => $name,
                'label' => $label instanceof TranslatableInterface
                    ? $label->trans($this->symfonyTranslator)
                    : $label,
            ];
        }

        return new JsonResponse(['providers' => $out]);
    }

    /**
     * Body, all optional: `{"paths", "overwrite", "provider"}`. Omitting
     * `paths` translates every missing or outdated field of the block.
     *
     * @see docs/internals/i18n.md#machine-translation-is-a-seam
     */
    #[Route('/block/{id}/{locale}/translate', name: 'content_blocks_i18n_block_translate', methods: ['POST'], requirements: ['id' => '\d+', 'locale' => '[A-Za-z0-9_-]+'])]
    public function translateBlock(int $id, string $locale, Request $request): JsonResponse
    {
        $csrf = $this->csrfFailureOrNull($request);

        if ($csrf !== null) {
            return $csrf;
        }

        $block = $this->em->find(Block::class, $id);

        if ($block === null) {
            return new JsonResponse(['error' => 'not_found'], Response::HTTP_NOT_FOUND);
        }

        $area = $block->getColumn()?->getSection()?->getContentArea();

        if ($area === null || !$this->accessChecker->canEdit($area)) {
            throw new ContentBlocksAccessDeniedException();
        }

        $payload = $this->payload($request);
        if ($unknown = $this->unknownProviderOrNull($payload)) {
            return $unknown;
        }
        // array_values: a JSON object would otherwise arrive keyed, not a list.
        $paths = \is_array($payload['paths'] ?? null)
            ? array_values(array_map(strval(...), $payload['paths']))
            : null;

        $result = $this->translator->translateBlock(
            $block,
            $locale,
            $paths,
            (bool) ($payload['overwrite'] ?? false),
            $this->providerName($payload),
        );

        $this->em->flush();

        return new JsonResponse([
            'result' => $result->toArray(),
            'block' => $this->inspector->inspectBlock($block, $locale)?->toArray(),
            'localePending' => $this->drafts?->hasPending($area, $locale) ?? false,
        ]);
    }

    /** A column's tab title; same body and answer as the block route. */
    #[Route('/column/{id}/{locale}/translate', name: 'content_blocks_i18n_column_translate', methods: ['POST'], requirements: ['id' => '\d+', 'locale' => '[A-Za-z0-9_-]+'])]
    public function translateColumn(int $id, string $locale, Request $request): JsonResponse
    {
        $csrf = $this->csrfFailureOrNull($request);

        if ($csrf !== null) {
            return $csrf;
        }

        $column = $this->em->find(Column::class, $id);

        if ($column === null) {
            return new JsonResponse(['error' => 'not_found'], Response::HTTP_NOT_FOUND);
        }

        $area = $column->getSection()?->getContentArea();

        if ($area === null || !$this->accessChecker->canEdit($area)) {
            throw new ContentBlocksAccessDeniedException();
        }

        $payload = $this->payload($request);
        if ($unknown = $this->unknownProviderOrNull($payload)) {
            return $unknown;
        }
        $paths = \is_array($payload['paths'] ?? null)
            ? array_values(array_map(strval(...), $payload['paths']))
            : null;

        $result = $this->translator->translateColumn(
            $column,
            $locale,
            $paths,
            (bool) ($payload['overwrite'] ?? false),
            $this->providerName($payload),
        );

        $this->em->flush();

        return new JsonResponse([
            'result' => $result->toArray(),
            'block' => $this->inspector->inspectColumn($column, $locale)?->toArray(),
            'localePending' => $this->drafts?->hasPending($area, $locale) ?? false,
        ]);
    }

    /** A section tab's title and subtitle; same body and answer. */
    #[Route('/section/{id}/{locale}/translate', name: 'content_blocks_i18n_section_translate', methods: ['POST'], requirements: ['id' => '\d+', 'locale' => '[A-Za-z0-9_-]+'])]
    public function translateSection(int $id, string $locale, Request $request): JsonResponse
    {
        $csrf = $this->csrfFailureOrNull($request);

        if ($csrf !== null) {
            return $csrf;
        }

        $section = $this->em->find(Section::class, $id);

        if ($section === null) {
            return new JsonResponse(['error' => 'not_found'], Response::HTTP_NOT_FOUND);
        }

        $area = $section->getContentArea();

        if ($area === null || !$this->accessChecker->canEdit($area)) {
            throw new ContentBlocksAccessDeniedException();
        }

        $payload = $this->payload($request);
        if ($unknown = $this->unknownProviderOrNull($payload)) {
            return $unknown;
        }
        $paths = \is_array($payload['paths'] ?? null)
            ? array_values(array_map(strval(...), $payload['paths']))
            : null;

        $result = $this->translator->translateSection(
            $section,
            $locale,
            $paths,
            (bool) ($payload['overwrite'] ?? false),
            $this->providerName($payload),
        );

        $this->em->flush();

        return new JsonResponse([
            'result' => $result->toArray(),
            'block' => $this->inspector->inspectSection($section, $locale)?->toArray(),
            'localePending' => $this->drafts?->hasPending($area, $locale) ?? false,
        ]);
    }

    /**
     * Translate the whole page, synchronously: one batched call is seconds,
     * and the editor wants the result rather than a job id.
     *
     * @see docs/internals/i18n.md#machine-translation-is-a-seam
     */
    #[Route('/area/{id}/{locale}/translate', name: 'content_blocks_i18n_area_translate', methods: ['POST'], requirements: ['id' => '\d+', 'locale' => '[A-Za-z0-9_-]+'])]
    public function translateArea(int $id, string $locale, Request $request): JsonResponse
    {
        $csrf = $this->csrfFailureOrNull($request);

        if ($csrf !== null) {
            return $csrf;
        }

        $area = $this->em->find(ContentArea::class, $id);

        if ($area === null) {
            return new JsonResponse(['error' => 'not_found'], Response::HTTP_NOT_FOUND);
        }

        if (!$this->accessChecker->canEdit($area)) {
            throw new ContentBlocksAccessDeniedException();
        }

        $payload = $this->payload($request);
        if ($unknown = $this->unknownProviderOrNull($payload)) {
            return $unknown;
        }

        $result = $this->translator->translateArea(
            $area,
            $locale,
            (bool) ($payload['overwrite'] ?? false),
            $this->providerName($payload),
        );

        $this->em->flush();

        return new JsonResponse([
            'result' => $result->toArray(),
            'progress' => $this->inspector->progressForArea($area, $locale)->toArray(),
        ]);
    }

    /** @return array<string, mixed> */
    private function payload(Request $request): array
    {
        $decoded = json_decode($request->getContent(), true);

        return \is_array($decoded) ? $decoded : [];
    }

    /** @param array<string, mixed> $payload */
    private function providerName(array $payload): ?string
    {
        $name = $payload['provider'] ?? null;

        return \is_string($name) && $name !== '' ? $name : null;
    }

    /**
     * An unknown name is the caller's mistake: a 400, not an exception whose
     * message lists the registered providers.
     *
     * @param array<string, mixed> $payload
     */
    private function unknownProviderOrNull(array $payload): ?JsonResponse
    {
        $name = $this->providerName($payload);
        if ($name === null || $this->providers->has($name)) {
            return null;
        }

        return new JsonResponse(['error' => 'unknown_provider'], Response::HTTP_BAD_REQUEST);
    }

    private function csrfFailureOrNull(Request $request): ?JsonResponse
    {
        $token = $request->headers->get('X-CSRF-Token', '');

        if (!$this->csrfTokenManager->isTokenValid(new CsrfToken(self::CSRF_TOKEN_ID, $token))) {
            return new JsonResponse(['error' => 'Invalid CSRF token'], Response::HTTP_FORBIDDEN);
        }

        return null;
    }
}
