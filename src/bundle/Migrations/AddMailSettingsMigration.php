<?php

declare(strict_types=1);

namespace Masilia\Bundle\IbexaForm\Migrations;

use DateTimeImmutable;
use Doctrine\DBAL\Schema\Schema;
use Ibexa\Contracts\DoctrineMigrations\Migrations\AbstractSqlMigration;
use Ibexa\Contracts\DoctrineMigrations\Migrations\IbexaMigrationInterface;

/**
 * The table of what the admin sets for the mails of the sites, for a project that already runs (`ibexa:doctrine:migrations:migrate`). A new
 * install gets it from `Resources/config/storage/schema.yaml`: the SQL here is what `ibexa:doctrine:schema:dump-sql` writes for that file.
 *
 * @internal
 */
final class AddMailSettingsMigration extends AbstractSqlMigration implements IbexaMigrationInterface
{
    private const string TABLE = 'masilia_form_mail_settings';

    public function getDescription(): string
    {
        return 'Creates the table of the settings of the mails of the sites (masilia/ibexa-form)';
    }

    public static function getTargetVersion(): string
    {
        return '5.0.0';
    }

    public static function getCreationDate(): DateTimeImmutable
    {
        return new DateTimeImmutable('2026-12-05 00:00:00');
    }

    public function up(Schema $schema): void
    {
        $this->skipUnlessMySql();

        // Nothing to do when the table is there (it came with the schema of a new install): the migration can be run twice.
        if ($schema->hasTable(self::TABLE)) {
            return;
        }

        $this->addSqlFile(__DIR__.'/sql/add-mail-settings-mysql.sql');
    }

    public function down(Schema $schema): void
    {
        $this->skipUnlessMySql();

        $this->addSql('DROP TABLE IF EXISTS '.self::TABLE);
    }

    /**
     * The SQL of this package is written for MySQL and MariaDB. On another platform the migration is skipped, with its reason, so that the
     * one command that runs every migration of the project (`ibexa:doctrine:migrations:migrate`) is not stopped by it; the tables then have
     * to come from the schema (`ibexa:doctrine:schema:dump-sql`).
     */
    private function skipUnlessMySql(): void
    {
        $this->skipIf(!$this->isMySQL() && !$this->isMariaDB(), 'masilia/ibexa-form writes its tables for MySQL and MariaDB only: this migration is skipped on this platform.');
    }
}
