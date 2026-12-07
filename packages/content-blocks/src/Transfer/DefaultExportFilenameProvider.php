<?php

declare(strict_types=1);

namespace ContentBlocks\Transfer;

use ContentBlocks\Entity\ContentArea;

/** `content-area-{id}-{date}-{time}`. */
final class DefaultExportFilenameProvider implements ExportFilenameProviderInterface
{
    public function getFilename(ContentArea $area): string
    {
        return sprintf('content-area-%d-%s', $area->getId(), date('Ymd-His'));
    }
}
