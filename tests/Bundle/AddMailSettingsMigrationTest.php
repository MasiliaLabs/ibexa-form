<?php

declare(strict_types=1);

namespace Masilia\IbexaForm\Tests\Bundle;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Platforms\MySQLPlatform;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\Exception\SkipMigration;
use Ibexa\Contracts\DoctrineMigrations\Migrations\MigrationRunContext;
use Masilia\Bundle\IbexaForm\Migrations\AddMailSettingsMigration;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/** The migration can be run twice: when the table is there (a new install made it from the schema) it does nothing. */
final class AddMailSettingsMigrationTest extends TestCase
{
    private function migration(AbstractPlatform $platform = new MySQLPlatform()): AddMailSettingsMigration
    {
        $connection = $this->createMock(Connection::class);
        $connection->method('getDatabasePlatform')->willReturn($platform);

        return new AddMailSettingsMigration($connection, new NullLogger(), new MigrationRunContext());
    }

    public function testItCreatesTheTableWhenItIsNotThere(): void
    {
        $migration = $this->migration();

        $migration->up(new Schema());

        self::assertCount(1, $migration->getSql());
        self::assertStringContainsString('CREATE TABLE masilia_form_mail_settings', $migration->getSql()[0]->getStatement());
    }

    public function testItDoesNothingWhenTheTableIsThere(): void
    {
        $schema = new Schema();
        $schema->createTable('masilia_form_mail_settings');
        $migration = $this->migration();

        $migration->up($schema);

        self::assertSame([], $migration->getSql());
    }

    public function testItDropsTheTableOnTheWayDown(): void
    {
        $migration = $this->migration();

        $migration->down(new Schema());

        self::assertSame('DROP TABLE IF EXISTS masilia_form_mail_settings', $migration->getSql()[0]->getStatement());
    }

    public function testOnAnotherPlatformItIsSkippedWithItsReasonInsteadOfStoppingTheRun(): void
    {
        $migration = $this->migration(new PostgreSQLPlatform());

        try {
            $migration->up(new Schema());
            self::fail('a migration written for MySQL is skipped on PostgreSQL');
        } catch (SkipMigration $skipped) {
            self::assertStringContainsString('MySQL and MariaDB only', $skipped->getMessage());
        }
        self::assertSame([], $migration->getSql());
    }
}
