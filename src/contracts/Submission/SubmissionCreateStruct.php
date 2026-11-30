<?php

declare(strict_types=1);

namespace Masilia\Contracts\IbexaFormBuilder\Submission;

/** What it takes to keep a submission: where the form is, and the answers. */
final readonly class SubmissionCreateStruct
{
    /** @param list<Answer> $answers In the order of the questions */
    public function __construct(
        public int $contentId,
        public int $fieldDefinitionId,
        public string $languageCode,
        public int $versionNo,
        public string $siteaccess,
        public ?int $userId,
        public array $answers,
    ) {
    }
}
