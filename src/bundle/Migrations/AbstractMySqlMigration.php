<?php

declare(strict_types=1);

namespace Masilia\Bundle\IbexaForm\Migrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\Migrations\AbstractMigration;
use RuntimeException;

/**
 * What the two migrations of the package share: the SQL is written for MySQL and MariaDB, in a file whose statements are separated by a
 * line of comment. On another platform a migration is skipped with its reason, so that the one command that runs every migration of
 * the project (`doctrine:migrations:migrate`) is not stopped by it; the tables then have to come from the schema
 * (`ibexa:doctrine:schema:dump-sql`).
 *
 * @internal
 */
abstract class AbstractMySqlMigration extends AbstractMigration
{
    private const string SEPARATOR = '-- masilia:sql-statement-separator';

    /** A table that is created is created by the server, which commits as it goes: there is nothing to roll back. */
    public function isTransactional(): bool
    {
        return false;
    }

    protected function skipUnlessMySql(): void
    {
        $this->skipIf(!$this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform, 'masilia/ibexa-form writes its tables for MySQL and MariaDB only: this migration is skipped on this platform.');
    }

    protected function addSqlFile(string $file): void
    {
        $contents = is_file($file) ? file_get_contents($file) : false;
        if ($contents === false) {
            throw new RuntimeException(sprintf('Unable to read the SQL file "%s".', $file));
        }

        foreach (explode(self::SEPARATOR, $contents) as $statement) {
            if (trim($statement) !== '') {
                $this->addSql(trim($statement));
            }
        }
    }
}
