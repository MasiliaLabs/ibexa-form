<?php

declare(strict_types=1);

namespace Masilia\IbexaForm\Persistence\Gateway;

use Doctrine\DBAL\ParameterType;

/**
 * The table of the answers of the submissions.
 *
 * @internal
 */
final class AnswerGateway extends AbstractTableGateway
{
    public const string TABLE = 'masilia_form_submission_answer';

    protected static function table(): string
    {
        return self::TABLE;
    }

    protected static function columns(): array
    {
        return [
            'id' => ParameterType::INTEGER,
            'submission_id' => ParameterType::INTEGER,
            'field_id' => ParameterType::STRING,
            'kind' => ParameterType::STRING,
            'label' => ParameterType::STRING,
            'value' => ParameterType::STRING,
            'position' => ParameterType::INTEGER,
        ];
    }
}
