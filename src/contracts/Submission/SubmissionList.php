<?php

declare(strict_types=1);

namespace Masilia\Contracts\IbexaForm\Submission;

/** A page of submissions, and how many there are in all. */
final readonly class SubmissionList
{
    /** @param list<Submission> $items */
    public function __construct(
        public array $items,
        public int $totalCount,
    ) {
    }
}
