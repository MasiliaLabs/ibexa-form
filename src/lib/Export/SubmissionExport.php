<?php

declare(strict_types=1);

namespace Masilia\IbexaFormBuilder\Export;

use Masilia\Contracts\IbexaFormBuilder\Definition\FormDefinition;
use Masilia\Contracts\IbexaFormBuilder\FieldKind\FieldKindRegistry;
use Masilia\Contracts\IbexaFormBuilder\Submission\Submission;

/**
 * The submissions of a form as the rows of a table: a column for each question, in the order of the form, under the name it has now;
 * the answers to a question that is gone since keep their column, under the name they had when they were given.
 *
 * @internal
 */
final readonly class SubmissionExport
{
    public function __construct(private FieldKindRegistry $kinds)
    {
    }

    /**
     * @param iterable<Submission> $submissions All of them: what the form no longer asks is found in them
     *
     * @return list<array{id: string, label: string}>
     */
    public function columns(?FormDefinition $definition, iterable $submissions): array
    {
        $columns = [];
        foreach ($definition->fields ?? [] as $field) {
            if ($this->kinds->has($field->kind) && $this->kinds->get($field->kind)->isInput()) {
                $columns[$field->id] = ['id' => $field->id, 'label' => $field->label];
            }
        }
        foreach ($submissions as $submission) {
            foreach ($submission->answers as $answer) {
                $columns[$answer->fieldId] ??= ['id' => $answer->fieldId, 'label' => $answer->label];
            }
        }

        return array_values($columns);
    }

    /**
     * @param list<array{id: string, label: string}> $columns
     * @param list<string>                           $base    The names of the columns that come first
     *
     * @return list<string>
     */
    public function headers(array $columns, array $base): array
    {
        return [...$base, ...array_map(static fn (array $column): string => $column['label'], $columns)];
    }

    /**
     * @param list<array{id: string, label: string}> $columns
     *
     * @return list<string>
     */
    public function row(Submission $submission, array $columns): array
    {
        $byField = [];
        foreach ($submission->answers as $answer) {
            $byField[$answer->fieldId] = $answer->value;
        }

        return [
            (string) $submission->id,
            $submission->created->format(DATE_ATOM),
            $submission->languageCode,
            $submission->userId === null ? '' : (string) $submission->userId,
            ...array_map(fn (array $column): string => self::value($byField[$column['id']] ?? null), $columns),
        ];
    }

    /** An answer as the text of a cell. */
    public static function value(mixed $value): string
    {
        return match (true) {
            $value === null => '',
            is_bool($value) => $value ? 'yes' : 'no',
            is_scalar($value) => (string) $value,
            is_array($value) && isset($value['name']) && is_scalar($value['name']) => (string) $value['name'],
            is_array($value) => implode(', ', array_map(static fn (mixed $item): string => is_scalar($item) ? (string) $item : '', $value)),
            default => '',
        };
    }
}
