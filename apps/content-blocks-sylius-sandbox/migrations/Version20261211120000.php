<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * When an area's public render last changed, and how many times: what a host
 * keys its HTTP cache on. Set by Publish only, never by a draft edit.
 *
 * Copy this into your own project when you upgrade `klehm/content-blocks`.
 * Written with the schema API so it runs on MySQL and PostgreSQL alike. An area
 * already live is backfilled at revision 1, dated by its last write: later
 * than its real last Publish, which only costs a cache one extra miss.
 *
 * @see docs/guide/caching.md
 */
final class Version20261211120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add cb_content_area.published_at and published_revision.';
    }

    public function up(Schema $schema): void
    {
        $table = $schema->getTable('cb_content_area');
        $table->addColumn('published_at', 'datetime_immutable', ['notnull' => false]);
        $table->addColumn('published_revision', 'integer', ['default' => 0]);
    }

    public function postUp(Schema $schema): void
    {
        $this->connection->executeStatement(<<<'SQL'
            UPDATE cb_content_area
               SET published_revision = 1,
                   published_at = COALESCE(updated_at, CURRENT_TIMESTAMP)
             WHERE EXISTS (
                 SELECT 1 FROM cb_section s
                  WHERE s.content_area_id = cb_content_area.id
                    AND s.published_at IS NOT NULL
             )
            SQL);
    }

    public function down(Schema $schema): void
    {
        $table = $schema->getTable('cb_content_area');
        $table->dropColumn('published_at');
        $table->dropColumn('published_revision');
    }
}
