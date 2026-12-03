<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Section tab titles and subtitles in other languages: the side table
 * `klehm/content-blocks-i18n` keeps a section's translated settings in.
 *
 * Copy this into your own project when you upgrade the i18n package. Same two
 * invariants as the column table: `ON DELETE CASCADE` on `section_id`, and one
 * row per section per language through the unique index.
 *
 * @see docs/internals/i18n.md#section-tabs-are-translated-beside-the-section
 */
final class Version20261203120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add cb_section_translation for klehm/content-blocks-i18n.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE TABLE cb_section_translation (
                id INT AUTO_INCREMENT NOT NULL,
                section_id INT NOT NULL,
                locale VARCHAR(16) NOT NULL,
                draft_values JSON DEFAULT NULL,
                draft_digests JSON DEFAULT NULL,
                published_values JSON DEFAULT NULL,
                published_digests JSON DEFAULT NULL,
                updated_at DATETIME NOT NULL,
                INDEX IDX_855C4C9DD823E37A (section_id),
                INDEX cb_section_translation_locale (locale),
                UNIQUE INDEX cb_section_translation_unique (section_id, locale),
                PRIMARY KEY (id)
            ) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB
            SQL);

        $this->addSql(<<<'SQL'
            ALTER TABLE cb_section_translation
                ADD CONSTRAINT FK_855C4C9DD823E37A
                FOREIGN KEY (section_id) REFERENCES cb_section (id)
                ON DELETE CASCADE
            SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE cb_section_translation');
    }
}
