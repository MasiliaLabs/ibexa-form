<?php

declare(strict_types=1);

namespace Masilia\IbexaFormBuilder\Persistence\Gateway;

use Doctrine\DBAL\Types\Types;
use Ibexa\Contracts\CorePersistence\Gateway\AbstractDoctrineDatabase;
use Ibexa\Contracts\CorePersistence\Gateway\DoctrineSchemaMetadata;
use Ibexa\Contracts\CorePersistence\Gateway\DoctrineSchemaMetadataInterface;
use Masilia\Contracts\IbexaFormBuilder\Submission\Submission;

/**
 * The table of the submissions, read and written with the gateway of ibexa/core-persistence: the criteria of a
 * {@see \Masilia\Contracts\IbexaFormBuilder\Submission\SubmissionQuery} go to `findBy()` and `countBy()` as they are.
 *
 * @phpstan-extends AbstractDoctrineDatabase<array{
 *     id: int,
 *     content_id: int,
 *     field_definition_id: int,
 *     language_code: string,
 *     version_no: int,
 *     siteaccess: string,
 *     user_id: int|null,
 *     created: int,
 * }>
 *
 * @internal
 */
final class SubmissionGateway extends AbstractDoctrineDatabase
{
    public const string TABLE = 'masilia_form_submission';

    protected function getTableName(): string
    {
        return self::TABLE;
    }

    protected function buildMetadata(): DoctrineSchemaMetadataInterface
    {
        return new DoctrineSchemaMetadata(
            $this->connection,
            Submission::class,
            self::TABLE,
            [
                'id' => Types::INTEGER,
                'content_id' => Types::INTEGER,
                'field_definition_id' => Types::INTEGER,
                'language_code' => Types::STRING,
                'version_no' => Types::INTEGER,
                'siteaccess' => Types::STRING,
                'user_id' => Types::INTEGER,
                'created' => Types::INTEGER,
            ],
            ['id'],
        );
    }

    /**
     * @param array<string, mixed> $data The columns, without `id`
     *
     * @return int The id of the new row
     */
    public function insert(array $data): int
    {
        return $this->doInsert($data);
    }

    /** @param array<string, mixed> $criteria The columns that the rows to delete have (the answers go with them: the foreign key cascades) */
    public function delete(array $criteria): void
    {
        $this->doDelete($criteria);
    }
}
