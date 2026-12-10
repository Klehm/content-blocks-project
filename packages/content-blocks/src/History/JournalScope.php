<?php

declare(strict_types=1);

namespace ContentBlocks\History;

use ContentBlocks\Entity\Block;
use ContentBlocks\Entity\Column;
use ContentBlocks\Entity\ContentArea;
use ContentBlocks\Entity\Section;

/**
 * How much of the draft one recorded action is allowed to have moved.
 *
 * @see docs/internals/history.md#the-delta-is-a-targeted-read
 *
 * @internal
 */
final class JournalScope
{
    private function __construct(
        private readonly Block|Column|Section|null $target,
        private readonly bool $order = false,
        /** @var list<Section> */
        private readonly array $withSettings = [],
        private readonly bool $withColumns = false,
    ) {
    }

    /** Every section and block rank of the area, and nothing else. */
    /** Whether a capture reads every section, column and block of the area. */
    public function walksArea(): bool
    {
        return $this->target === null;
    }

    public static function viewportOrder(): self
    {
        return new self(null, true);
    }

    /** Every section, column and block of the area — where things sit. */
    public static function structure(): self
    {
        return new self(null);
    }

    /** The structure, plus the settings of sections changed with it. */
    public static function structureAndSettings(Section ...$sections): self
    {
        return new self(null, false, array_values($sections));
    }

    public static function blockData(Block $block): self
    {
        return new self($block);
    }

    public static function columnSettings(Column $column): self
    {
        return new self($column);
    }

    public static function sectionSettings(Section $section): self
    {
        return new self($section);
    }

    /** A section's settings and those of its columns, saved together. */
    public static function sectionAndColumns(Section $section): self
    {
        return new self($section, false, [], true);
    }

    public function capture(ContentArea $area): AreaStateSnapshot
    {
        return match (true) {
            $this->target instanceof Block => AreaStateSnapshot::blockData($this->target),
            $this->target instanceof Column => AreaStateSnapshot::columnSettings($this->target),
            $this->target instanceof Section && $this->withColumns => array_reduce(
                $this->target->getColumns()->toArray(),
                static fn (AreaStateSnapshot $snapshot, Column $c): AreaStateSnapshot => $snapshot
                    ->with(AreaStateSnapshot::columnSettings($c)),
                AreaStateSnapshot::sectionSettings($this->target),
            ),
            $this->target instanceof Section => AreaStateSnapshot::sectionSettings($this->target),
            $this->order => AreaStateSnapshot::viewportOrder($area),
            $this->withSettings !== [] => array_reduce(
                $this->withSettings,
                static fn (AreaStateSnapshot $snapshot, Section $s): AreaStateSnapshot => $snapshot
                    ->with(AreaStateSnapshot::sectionSettings($s)),
                AreaStateSnapshot::structure($area),
            ),
            default => AreaStateSnapshot::structure($area),
        };
    }
}
