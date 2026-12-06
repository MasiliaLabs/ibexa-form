<?php

declare(strict_types=1);

namespace Masilia\IbexaForm\Persistence\Gateway;

use Doctrine\DBAL\ParameterType;

/**
 * The table of the submissions: the criteria of a {@see \Masilia\Contracts\IbexaForm\Submission\SubmissionQuery} go to `findBy()` and
 * `countBy()` as they are.
 *
 * @internal
 */
final class SubmissionGateway extends AbstractTableGateway
{
    public const string TABLE = 'masilia_form_submission';

    protected static function table(): string
    {
        return self::TABLE;
    }

    protected static function columns(): array
    {
        return [
            'id' => ParameterType::INTEGER,
            'content_id' => ParameterType::INTEGER,
            'field_definition_id' => ParameterType::INTEGER,
            'language_code' => ParameterType::STRING,
            'version_no' => ParameterType::INTEGER,
            'siteaccess' => ParameterType::STRING,
            'user_id' => ParameterType::INTEGER,
            'created' => ParameterType::INTEGER,
        ];
    }

    /** @param array<string, mixed> $criteria The columns that the rows to delete have (the answers go with them: the foreign key cascades) */
    public function delete(array $criteria): void
    {
        $this->connection->delete(self::TABLE, $criteria, array_map(static fn (string $column): int => self::columns()[$column] ?? ParameterType::STRING, array_keys($criteria)));
    }
}
