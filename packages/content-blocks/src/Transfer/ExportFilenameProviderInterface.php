<?php

declare(strict_types=1);

namespace ContentBlocks\Transfer;

use ContentBlocks\Entity\ContentArea;

/**
 * Names the zip an editor downloads. Alias it to name exports after your own
 * entity rather than the area's id.
 *
 * @see docs/guide/host-services.md
 */
interface ExportFilenameProviderInterface
{
    /**
     * Any text, such as a page title: what a file name cannot hold is
     * replaced, `.zip` is added when missing, blank means the default name.
     */
    public function getFilename(ContentArea $area): string;
}
