<?php

declare(strict_types=1);

namespace Masilia\IbexaFormBuilder\Persistence\Gateway;

use Doctrine\DBAL\Types\Types;
use Ibexa\Contracts\CorePersistence\Gateway\AbstractDoctrineDatabase;
use Ibexa\Contracts\CorePersistence\Gateway\DoctrineSchemaMetadata;
use Ibexa\Contracts\CorePersistence\Gateway\DoctrineSchemaMetadataInterface;
use Masilia\Contracts\IbexaFormBuilder\Submission\Answer;

/**
 * The table of the answers of the submissions. A row is deleted with its submission (foreign key, on delete cascade).
 *
 * @phpstan-extends AbstractDoctrineDatabase<array{
 *     id: int,
 *     submission_id: int,
 *     field_id: string,
 *     kind: string,
 *     label: string,
 *     value: string|null,
 *     position: int,
 * }>
 *
 * @internal
 */
final class AnswerGateway extends AbstractDoctrineDatabase
{
    public const string TABLE = 'masilia_form_submission_answer';

    protected function getTableName(): string
    {
        return self::TABLE;
    }

    protected function buildMetadata(): DoctrineSchemaMetadataInterface
    {
        return new DoctrineSchemaMetadata(
            $this->connection,
            Answer::class,
            self::TABLE,
            [
                'id' => Types::INTEGER,
                'submission_id' => Types::INTEGER,
                'field_id' => Types::STRING,
                'kind' => Types::STRING,
                'label' => Types::STRING,
                'value' => Types::TEXT,
                'position' => Types::INTEGER,
            ],
            ['id'],
        );
    }

    /** @param array<string, mixed> $data The columns, without `id` */
    public function insert(array $data): int
    {
        return $this->doInsert($data);
    }
}
