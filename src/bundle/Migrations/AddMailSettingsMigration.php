<?php

declare(strict_types=1);

namespace Masilia\Bundle\IbexaFormBuilder\Migrations;

use DateTimeImmutable;
use Doctrine\DBAL\Schema\Schema;
use Ibexa\Contracts\DoctrineMigrations\Migrations\AbstractSqlMigration;
use Ibexa\Contracts\DoctrineMigrations\Migrations\IbexaMigrationInterface;
use Ibexa\Contracts\DoctrineMigrations\Migrations\SqlPlatform;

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
        return 'Creates the table of the settings of the mails of the sites (masilia/ibexa-form-builder)';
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
        $this->abortIfUnsupportedPlatform(SqlPlatform::MYSQL, SqlPlatform::MARIADB);

        // Nothing to do when the table is there (it came with the schema of a new install): the migration can be run twice.
        if ($schema->hasTable(self::TABLE)) {
            return;
        }

        $this->addSqlFile(__DIR__.'/sql/add-mail-settings-mysql.sql');
    }

    public function down(Schema $schema): void
    {
        $this->abortIfUnsupportedPlatform(SqlPlatform::MYSQL, SqlPlatform::MARIADB);

        $this->addSql('DROP TABLE IF EXISTS '.self::TABLE);
    }
}
