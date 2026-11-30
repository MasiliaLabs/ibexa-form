<?php

declare(strict_types=1);

namespace Masilia\IbexaFormBuilder\Persistence;

use DateTimeImmutable;
use JsonException;
use Masilia\Contracts\IbexaFormBuilder\Submission\Answer;
use Masilia\Contracts\IbexaFormBuilder\Submission\Submission;

/**
 * The rows of the two tables, as the values of the contracts, and the other way round for the value of an answer (JSON).
 *
 * @internal
 */
final class SubmissionMapper
{
    /**
     * @param array<string, mixed>       $row
     * @param list<array<string, mixed>> $answerRows In the order of the questions
     */
    public function toSubmission(array $row, array $answerRows): Submission
    {
        return new Submission(
            (int) $row['id'],
            (int) $row['content_id'],
            (int) $row['field_definition_id'],
            (string) $row['language_code'],
            (int) $row['version_no'],
            (string) $row['siteaccess'],
            $row['user_id'] === null ? null : (int) $row['user_id'],
            (new DateTimeImmutable())->setTimestamp((int) $row['created']),
            array_map($this->toAnswer(...), $answerRows),
        );
    }

    /** @param array<string, mixed> $row */
    private function toAnswer(array $row): Answer
    {
        return new Answer((string) $row['field_id'], (string) $row['kind'], (string) $row['label'], $this->decode($row['value']));
    }

    /** What is stored for the value of an answer: nothing for nothing, JSON for the rest. */
    public function encode(mixed $value): ?string
    {
        return $value === null ? null : json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    private function decode(mixed $stored): mixed
    {
        if (!is_string($stored)) {
            return null;
        }

        try {
            return json_decode($stored, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            // not written by this package (by hand, say): shown as it is rather than lost
            return $stored;
        }
    }
}
