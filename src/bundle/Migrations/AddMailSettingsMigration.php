<?php

declare(strict_types=1);

namespace Masilia\Bundle\IbexaForm\Migrations;

use Doctrine\DBAL\Schema\Schema;

/**
 * The table of what the admin sets for the mails of the sites, for a project that already runs (`doctrine:migrations:migrate`). A new
 * install gets it from `Resources/config/storage/schema.yaml`: the SQL here is what `ibexa:doctrine:schema:dump-sql` writes for that file.
 *
 * @internal
 */
final class AddMailSettingsMigration extends AbstractMySqlMigration
{
    private const string TABLE = 'masilia_form_mail_settings';

    public function getDescription(): string
    {
        return 'Creates the table of the settings of the mails of the sites (masilia/ibexa-form)';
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
}
