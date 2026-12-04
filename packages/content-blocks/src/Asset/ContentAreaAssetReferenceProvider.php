<?php

declare(strict_types=1);

namespace ContentBlocks\Asset;

use ContentBlocks\Entity\Block;
use ContentBlocks\Entity\Column;
use ContentBlocks\Entity\Section;
use Doctrine\ORM\AbstractQuery;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Asset references held by content itself: every block's data, section and
 * column settings — both twins, soft-deleted rows included, streamed.
 *
 * @see docs/internals/assets.md#what-the-core-providers-count
 */
final class ContentAreaAssetReferenceProvider implements AssetReferenceProviderInterface
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly AssetReferenceCollector $collector,
    ) {
    }

    /**
     * @return iterable<string>
     */
    public function referencedAssetPaths(): iterable
    {
        yield from $this->pathsIn(
            'SELECT b.publishedData AS published, b.draftData AS draft FROM ' . Block::class . ' b',
        );

        yield from $this->pathsIn(
            'SELECT s.publishedSettings AS published, s.draftSettings AS draft FROM ' . Section::class . ' s',
        );

        // A column's background image, see rendering.md#column-styling.
        yield from $this->pathsIn(
            'SELECT c.publishedSettings AS published, c.draftSettings AS draft FROM ' . Column::class . ' c',
        );
    }

    /**
     * @return iterable<string>
     */
    private function pathsIn(string $dql): iterable
    {
        $rows = $this->em->createQuery($dql)->toIterable([], AbstractQuery::HYDRATE_SCALAR);

        foreach ($rows as $row) {
            foreach (['published', 'draft'] as $slot) {
                // Scalar hydration hands back the raw JSON string, not an
                // array — see JsonPayload, and do not "simplify" this away.
                $payload = JsonPayload::decode(\is_array($row) ? ($row[$slot] ?? null) : null);
                if ($payload === []) {
                    continue;
                }

                yield from $this->collector->collect($payload);
            }
        }
    }
}
