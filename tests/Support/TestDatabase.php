<?php

declare(strict_types=1);

namespace Masilia\IbexaFormBuilder\Tests\Support;

use ArrayObject;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Ibexa\Contracts\CoreSearch\Values\Query\CriterionMapper;
use Ibexa\CorePersistence\Gateway\DoctrineSchemaMetadataRegistry;
use Ibexa\CoreSearch\CriterionMapper\FieldValueCriterionMapper;
use Ibexa\CoreSearch\CriterionMapper\LogicalAndCriterionMapper;
use Ibexa\CoreSearch\CriterionMapper\LogicalOrCriterionMapper;
use Ibexa\DoctrineSchema\Importer\SchemaImporter;
use Masilia\IbexaFormBuilder\Persistence\Gateway\AnswerGateway;
use Masilia\IbexaFormBuilder\Persistence\Gateway\SubmissionGateway;
use Masilia\IbexaFormBuilder\Persistence\SubmissionHandler;
use Masilia\IbexaFormBuilder\Persistence\SubmissionMapper;

/**
 * The tables of the package in a SQLite database in memory, made from the very `schema.yaml` that a new install uses, with the
 * handler on top of them wired as the container does.
 */
final class TestDatabase
{
    public readonly Connection $connection;
    public readonly SubmissionHandler $handler;
    public readonly SubmissionGateway $submissions;
    public readonly AnswerGateway $answers;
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

        $gateways = new ArrayObject();
        $registry = new DoctrineSchemaMetadataRegistry($gateways);
        $this->submissions = new SubmissionGateway($this->connection, $registry);
        $this->answers = new AnswerGateway($this->connection, $registry);
        $gateways->append($this->submissions);
        $gateways->append($this->answers);

        $this->clock = new FixedClock(new DateTimeImmutable('2026-06-15 10:00:00 UTC'));
        $this->handler = new SubmissionHandler(
            $this->connection,
            $this->submissions,
            $this->answers,
            new SubmissionMapper(),
            new CriterionMapper([new FieldValueCriterionMapper(), new LogicalAndCriterionMapper(), new LogicalOrCriterionMapper()]),
            $this->clock,
        );
    }

    public function clock(): FixedClock
    {
        return $this->clock;
    }
}
