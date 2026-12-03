<?php

declare(strict_types=1);

namespace ContentBlocks\I18n\Entity;

use ContentBlocks\Entity\Section;
use ContentBlocks\I18n\Repository\SectionTranslationRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * One section's settings in one target locale: its tab title and subtitle.
 * Same payload and draft/published rules as {@see ColumnTranslation}.
 *
 * @see docs/internals/i18n.md#section-tabs-are-translated-beside-the-section
 */
#[ORM\Entity(repositoryClass: SectionTranslationRepository::class)]
#[ORM\Table(name: 'cb_section_translation')]
#[ORM\UniqueConstraint(name: 'cb_section_translation_unique', columns: ['section_id', 'locale'])]
#[ORM\Index(name: 'cb_section_translation_locale', columns: ['locale'])]
class SectionTranslation
{
    use TranslationPayload;

    public const TITLE = 'tabTitle';
    public const SUBTITLE = 'tabSubtitle';

    /** The paths a section carries: its own setting keys (`SectionTabs`). */
    public const PATHS = [self::TITLE, self::SUBTITLE];

    /** The longest the section sidebar takes, the subtitle's. */
    public const MAX_LENGTH = 160;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Section::class)]
    #[ORM\JoinColumn(name: 'section_id', nullable: false, onDelete: 'CASCADE')]
    private ?Section $section = null;

    #[ORM\Column(length: 16)]
    private string $locale = '';

    public function __construct(?Section $section = null, string $locale = '')
    {
        $this->section = $section;
        $this->locale = $locale;
        $this->updatedAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getSection(): ?Section
    {
        return $this->section;
    }

    public function getLocale(): string
    {
        return $this->locale;
    }
}
