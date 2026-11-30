<?php

declare(strict_types=1);

namespace Masilia\IbexaFormBuilder\Persistence;

use Doctrine\DBAL\Connection;
use Ibexa\Contracts\CoreSearch\Values\Query\CriterionMapper;
use Ibexa\Contracts\CoreSearch\Values\Query\SortDirection;
use LogicException;
use Masilia\Contracts\IbexaFormBuilder\Submission\Submission;
use Masilia\Contracts\IbexaFormBuilder\Submission\SubmissionCreateStruct;
use Masilia\Contracts\IbexaFormBuilder\Submission\SubmissionList;
use Masilia\Contracts\IbexaFormBuilder\Submission\SubmissionQuery;
use Masilia\IbexaFormBuilder\Persistence\Gateway\AnswerGateway;
use Masilia\IbexaFormBuilder\Persistence\Gateway\SubmissionGateway;
use Psr\Clock\ClockInterface;

/**
 * What the two tables hold, without any right asked: the criteria of ibexa/core-search become the expression of the gateway, the
 * gateway reads and writes. The rights are the business of the service above.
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
        private CriterionMapper $criteria,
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
        $criteria = $this->criteriaOf($query);
        $rows = $this->submissions->findBy($criteria, $this->orderOf($query), $query->getLimit(), $query->getOffset());
        $answers = $this->answersOf(array_map(static fn (array $row): int => $row['id'], $rows));

        return new SubmissionList(
            array_values(array_map(fn (array $row): Submission => $this->mapper->toSubmission($row, $answers[$row['id']] ?? []), $rows)),
            $this->submissions->countBy($criteria),
        );
    }

    public function count(SubmissionQuery $query): int
    {
        return $this->submissions->countBy($this->criteriaOf($query));
    }

    public function delete(int $id): void
    {
        $this->submissions->delete(['id' => $id]);
    }

    /** @return int The number of submissions deleted */
    public function deleteByContent(int $contentId): int
    {
        $count = $this->submissions->countBy(['content_id' => $contentId]);
        $this->submissions->delete(['content_id' => $contentId]);

        return $count;
    }

    /** @return \Doctrine\Common\Collections\Expr\Expression|array<string, mixed> */
    private function criteriaOf(SubmissionQuery $query): \Doctrine\Common\Collections\Expr\Expression|array
    {
        $criterion = $query->getQuery();

        return $criterion === null ? [] : $this->criteria->handle($criterion);
    }

    /** @return array<string, 'ASC'|'DESC'> */
    private function orderOf(SubmissionQuery $query): array
    {
        $order = [];
        foreach ($query->getSortClauses() as $clause) {
            $order[$clause->getField()] = $clause->getDirection() === SortDirection::DESC ? 'DESC' : 'ASC';
        }

        return $order;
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
        foreach ($this->answers->findBy(['submission_id' => $submissionIds], ['submission_id' => 'ASC', 'position' => 'ASC']) as $row) {
            $bySubmission[$row['submission_id']][] = $row;
        }

        return $bySubmission;
    }
}
