<?php

declare(strict_types=1);

namespace Masilia\Bundle\IbexaForm\Migrations;

use Doctrine\DBAL\Schema\Schema;

/**
 * The tables of the submissions, for a project that already runs (`doctrine:migrations:migrate`). A new install gets them from
 * `Resources/config/storage/schema.yaml`: the SQL here is what `ibexa:doctrine:schema:dump-sql` writes for that file.
 *
 * @internal
 */
final class InstallSchemaMigration extends AbstractMySqlMigration
{
    private const string SUBMISSIONS = 'masilia_form_submission';
    private const string ANSWERS = 'masilia_form_submission_answer';

    public function getDescription(): string
    {
        return 'Creates the tables of the submissions of the forms (masilia/ibexa-form)';
    }

    public function up(Schema $schema): void
    {
        $this->skipUnlessMySql();

        // Nothing to do when the tables are there (they came with the schema of a new install): the migration can be run twice.
        if ($schema->hasTable(self::SUBMISSIONS) && $schema->hasTable(self::ANSWERS)) {
            return;
        }

        $this->addSqlFile(__DIR__.'/sql/install-schema-mysql.sql');
    }

    public function down(Schema $schema): void
    {
        $this->skipUnlessMySql();

        // The answers first: they hold the foreign key.
        $this->addSql('DROP TABLE IF EXISTS '.self::ANSWERS);
        $this->addSql('DROP TABLE IF EXISTS '.self::SUBMISSIONS);
    }
}
