<?php

declare(strict_types=1);

namespace App\ContentBlocks\Transfer;

use App\Entity\Page;
use ContentBlocks\Entity\ContentArea;
use ContentBlocks\Transfer\ExportFilenameProviderInterface;
use Doctrine\ORM\EntityManagerInterface;

/** Names an exported zip after the page that owns the area. */
final class PageExportFilenameProvider implements ExportFilenameProviderInterface
{
    public function __construct(
        private readonly EntityManagerInterface $em,
    ) {
    }

    public function getFilename(ContentArea $area): string
    {
        $page = $this->em->getRepository(Page::class)->findOneBy(['contentArea' => $area]);

        return $page instanceof Page ? $page->getTitle() : '';
    }
}
