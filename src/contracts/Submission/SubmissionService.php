<?php

declare(strict_types=1);

namespace Masilia\Contracts\IbexaFormBuilder\Submission;

use Ibexa\Contracts\Core\Repository\Exceptions\NotFoundException;
use Ibexa\Contracts\Core\Repository\Exceptions\UnauthorizedException;
use Ibexa\Contracts\Core\Repository\Values\Content\ContentInfo;

/** The submissions of the forms: what the visitors sent, kept for the editors. */
interface SubmissionService
{
    /** Keeps a submission that passed the validation of the form: the visitor does not need any right for it. */
    public function createSubmission(SubmissionCreateStruct $struct): Submission;

    /**
     * @throws NotFoundException
     * @throws UnauthorizedException when the user may not read the submissions of this form
     */
    public function loadSubmission(int $id): Submission;

    /** @throws UnauthorizedException when the user may not read the submissions of this form */
    public function findSubmissions(SubmissionQuery $query): SubmissionList;

    /** @throws UnauthorizedException when the user may not read the submissions of this form */
    public function countSubmissions(SubmissionQuery $query): int;

    /** @throws UnauthorizedException when the user may not delete the submissions of this form */
    public function deleteSubmission(Submission $submission): void;

    /**
     * Deletes every submission of a content (used when the content is deleted).
     *
     * @return int The number of submissions deleted
     */
    public function deleteSubmissionsOf(ContentInfo $contentInfo): int;
}
