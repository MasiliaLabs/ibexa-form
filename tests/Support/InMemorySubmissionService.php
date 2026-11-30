<?php

declare(strict_types=1);

namespace Masilia\IbexaFormBuilder\Tests\Support;

use DateTimeImmutable;
use Ibexa\Contracts\Core\Repository\Values\Content\ContentInfo;
use LogicException;
use Masilia\Contracts\IbexaFormBuilder\Submission\Submission;
use Masilia\Contracts\IbexaFormBuilder\Submission\SubmissionCreateStruct;
use Masilia\Contracts\IbexaFormBuilder\Submission\SubmissionList;
use Masilia\Contracts\IbexaFormBuilder\Submission\SubmissionQuery;
use Masilia\Contracts\IbexaFormBuilder\Submission\SubmissionService;
use RuntimeException;

/** The submissions in an array, with no right asked: what the processors keep is what the tests read. */
class InMemorySubmissionService implements SubmissionService
{
    /** @var list<Submission> */
    public array $kept = [];
    public bool $fails = false;

    public function createSubmission(SubmissionCreateStruct $struct): Submission
    {
        if ($this->fails) {
            throw new RuntimeException('the database is gone');
        }

        return $this->kept[] = new Submission(
            count($this->kept) + 1,
            $struct->contentId,
            $struct->fieldDefinitionId,
            $struct->languageCode,
            $struct->versionNo,
            $struct->siteaccess,
            $struct->userId,
            new DateTimeImmutable('2026-06-15 10:00:00 UTC'),
            $struct->answers,
        );
    }

    public function loadSubmission(int $id): Submission
    {
        throw new LogicException('not needed');
    }

    public function findSubmissions(SubmissionQuery $query): SubmissionList
    {
        return new SubmissionList($this->kept, count($this->kept));
    }

    public function countSubmissions(SubmissionQuery $query): int
    {
        return count($this->kept);
    }

    public function deleteSubmission(Submission $submission): void
    {
    }

    public function deleteSubmissionsOf(ContentInfo $contentInfo): int
    {
        return 0;
    }
}
