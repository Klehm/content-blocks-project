<?php

declare(strict_types=1);

namespace ContentBlocks\Entity;

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'cb_content_area')]
class ContentArea
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    /**
     * Touched by the onFlush listener on any descendant change. Nullable only
     * for rows written before the column existed.
     *
     * @see docs/internals/publishing.md#why-the-touch-listener-hooks-onflush
     */
    #[ORM\Column(name: 'updated_at', type: 'datetime_immutable', nullable: true)]
    private ?\DateTimeImmutable $updatedAt = null;

    /**
     * "Last written under version N", **not** "conforms to N" — a targeting
     * index for migrations, never a guarantee. `null` means unknown, not 0.
     *
     * @see docs/internals/versioning.md#the-content-version
     */
    #[ORM\Column(name: 'content_version', type: 'integer', nullable: true)]
    private ?int $contentVersion = null;

    /**
     * When the public render last changed, and how many times: what a host
     * keys its HTTP cache on. Drafts never move them.
     *
     * @see docs/guide/caching.md
     */
    #[ORM\Column(name: 'published_at', type: 'datetime_immutable', nullable: true)]
    private ?\DateTimeImmutable $publishedAt = null;

    #[ORM\Column(name: 'published_revision', type: 'integer', options: ['default' => 0])]
    private int $publishedRevision = 0;

    /** @var Collection<int, Section> */
    #[ORM\OneToMany(mappedBy: 'contentArea', targetEntity: Section::class, cascade: ['persist', 'remove'], orphanRemoval: true)]
    #[ORM\OrderBy(['position' => 'ASC'])]
    private Collection $sections;

    public function __construct()
    {
        $this->sections = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getUpdatedAt(): ?\DateTimeImmutable
    {
        return $this->updatedAt;
    }

    /** @internal Stamped by ContentAreaTouchListener. */
    public function setUpdatedAt(?\DateTimeImmutable $updatedAt): self
    {
        $this->updatedAt = $updatedAt;

        return $this;
    }

    /** Null until the first Publish. */
    public function getPublishedAt(): ?\DateTimeImmutable
    {
        return $this->publishedAt;
    }

    /** 0 until the first Publish, then one more on each. */
    public function getPublishedRevision(): int
    {
        return $this->publishedRevision;
    }

    /** @internal Called by the publisher, and only there. */
    public function markPublished(\DateTimeImmutable $at): void
    {
        $this->publishedAt = $at;
        ++$this->publishedRevision;
    }

    public function getContentVersion(): ?int
    {
        return $this->contentVersion;
    }

    public function setContentVersion(?int $contentVersion): self
    {
        $this->contentVersion = $contentVersion;

        return $this;
    }

    /** @return Collection<int, Section> */
    public function getSections(): Collection
    {
        return $this->sections;
    }

    public function addSection(Section $section): self
    {
        if (!$this->sections->contains($section)) {
            $this->sections->add($section);
            $section->setContentArea($this);
        }

        return $this;
    }

    public function removeSection(Section $section): self
    {
        if ($this->sections->removeElement($section)) {
            if ($section->getContentArea() === $this) {
                $section->setContentArea(null);
            }
        }

        return $this;
    }

    public function hasUnpublishedChanges(): bool
    {
        foreach ($this->sections as $section) {
            if ($section->hasUnpublishedChanges()) {
                return true;
            }
            foreach ($section->getColumns() as $column) {
                if ($column->hasUnpublishedChanges()) {
                    return true;
                }
                foreach ($column->getBlocks() as $block) {
                    if ($block->hasUnpublishedChanges()) {
                        return true;
                    }
                }
            }
        }

        return false;
    }
}
