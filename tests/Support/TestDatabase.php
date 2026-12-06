<?php

declare(strict_types=1);

namespace Masilia\IbexaForm\Tests\Support;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Ibexa\DoctrineSchema\Importer\SchemaImporter;
use Masilia\IbexaForm\Persistence\Gateway\AnswerGateway;
use Masilia\IbexaForm\Persistence\Gateway\SubmissionGateway;
use Masilia\IbexaForm\Persistence\SubmissionHandler;
use Masilia\IbexaForm\Persistence\SubmissionMapper;

/**
 * The tables of the package in a SQLite database in memory, made from the very `schema.yaml` that a new install uses, with the
 * handler on top of them wired as the container does.
 */
final readonly class TestDatabase
{
    public Connection $connection;
    public SubmissionHandler $handler;
    public SubmissionGateway $submissions;
    public AnswerGateway $answers;
    private FixedClock $clock;

    public function __construct()
    {
        $this->connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        // SQLite ignores foreign keys unless it is asked to follow them: the cascade is part of what is tested.
        $this->connection->executeStatement('PRAGMA foreign_keys = ON');

        $schema = (new SchemaImporter())->importFromFile(__DIR__.'/../../src/bundle/Resources/config/storage/schema.yaml');
        foreach ($schema->toSql($this->connection->getDatabasePlatform()) as $sql) {
            $this->connection->executeStatement($sql);
        }

        $this->submissions = new SubmissionGateway($this->connection);
        $this->answers = new AnswerGateway($this->connection);

        $this->clock = new FixedClock(new DateTimeImmutable('2026-06-15 10:00:00 UTC'));
        $this->handler = new SubmissionHandler(
            $this->connection,
            $this->submissions,
            $this->answers,
            new SubmissionMapper(),
            $this->clock,
        );
    }

    public function clock(): FixedClock
    {
        return $this->clock;
    }
}
