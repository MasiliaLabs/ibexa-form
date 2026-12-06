<?php

declare(strict_types=1);

namespace Masilia\IbexaForm\Persistence;

use Doctrine\DBAL\Connection;
use Ibexa\Contracts\CoreSearch\Values\Query\Criterion\FieldValueCriterion;
use Ibexa\Contracts\CoreSearch\Values\Query\SortClause\FieldValueSortClause;
use LogicException;
use Masilia\Contracts\IbexaForm\Submission\Submission;
use Masilia\Contracts\IbexaForm\Submission\SubmissionCreateStruct;
use Masilia\Contracts\IbexaForm\Submission\SubmissionList;
use Masilia\Contracts\IbexaForm\Submission\SubmissionQuery;
use Masilia\IbexaForm\Persistence\Gateway\AnswerGateway;
use Masilia\IbexaForm\Persistence\Gateway\SubmissionGateway;
use Psr\Clock\ClockInterface;

/**
 * What the two tables hold, without any right asked: the criteria of ibexa/core-search go to the gateways, which put them in SQL, and
 * the gateways read and write. The rights are the business of the service above.
 *
 * @internal
 */
final readonly class SubmissionHandler
{
    public function __construct(
        private Connection $connection,
        private SubmissionGateway $submissions,
        private AnswerGateway $answers,
        private SubmissionMapper $mapper,
        private ClockInterface $clock,
    ) {
    }

    /** A submission and its answers are written together or not at all. */
    public function create(SubmissionCreateStruct $struct): Submission
    {
        $id = $this->connection->transactional(function () use ($struct): int {
            $id = $this->submissions->insert([
                'content_id' => $struct->contentId,
                'field_definition_id' => $struct->fieldDefinitionId,
                'language_code' => $struct->languageCode,
                'version_no' => $struct->versionNo,
                'siteaccess' => $struct->siteaccess,
                'user_id' => $struct->userId,
                'created' => $this->clock->now()->getTimestamp(),
            ]);

            foreach ($struct->answers as $position => $answer) {
                $this->answers->insert([
                    'submission_id' => $id,
                    'field_id' => $answer->fieldId,
                    'kind' => $answer->kind,
                    'label' => $answer->label,
                    'value' => $this->mapper->encode($answer->value),
                    'position' => $position,
                ]);
            }

            return $id;
        });

        return $this->load($id) ?? throw new LogicException(sprintf('The submission %d has just been written and is not there.', $id));
    }

    public function load(int $id): ?Submission
    {
        $row = $this->submissions->findById($id);
        if ($row === null) {
            return null;
        }

        return $this->mapper->toSubmission($row, $this->answersOf([$id])[$id] ?? []);
    }

    public function find(SubmissionQuery $query): SubmissionList
    {
        $criterion = $query->getQuery();
        $rows = $this->submissions->findBy($criterion, $query->getSortClauses(), $query->getLimit(), $query->getOffset());
        $answers = $this->answersOf(array_map(static fn (array $row): int => (int) $row['id'], $rows));

        return new SubmissionList(
            array_map(fn (array $row): Submission => $this->mapper->toSubmission($row, $answers[(int) $row['id']] ?? []), $rows),
            $this->submissions->countBy($criterion),
        );
    }

    public function count(SubmissionQuery $query): int
    {
        return $this->submissions->countBy($query->getQuery());
    }

    public function delete(int $id): void
    {
        $this->submissions->delete(['id' => $id]);
    }

    /** @return int The number of submissions deleted */
    public function deleteByContent(int $contentId): int
    {
        $count = $this->submissions->countBy(new FieldValueCriterion('content_id', $contentId));
        $this->submissions->delete(['content_id' => $contentId]);

        return $count;
    }

    /**
     * @param array<int, int> $submissionIds
     *
     * @return array<int, list<array<string, mixed>>> The rows of the answers, by submission, in the order of the questions
     */
    private function answersOf(array $submissionIds): array
    {
        if ($submissionIds === []) {
            return [];
        }

        $bySubmission = [];
        foreach ($this->answers->findBy(new FieldValueCriterion('submission_id', array_values($submissionIds)), [new FieldValueSortClause('submission_id'), new FieldValueSortClause('position')]) as $row) {
            $bySubmission[(int) $row['submission_id']][] = $row;
        }

        return $bySubmission;
    }
}
