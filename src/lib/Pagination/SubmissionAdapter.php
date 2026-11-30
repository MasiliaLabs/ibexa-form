<?php

declare(strict_types=1);

namespace Masilia\IbexaFormBuilder\Pagination;

use Closure;
use Masilia\Contracts\IbexaFormBuilder\Submission\Submission;
use Masilia\Contracts\IbexaFormBuilder\Submission\SubmissionQuery;
use Masilia\Contracts\IbexaFormBuilder\Submission\SubmissionService;
use Pagerfanta\Adapter\AdapterInterface;

/**
 * The submissions of a search, a page at a time, for the pager of the admin. The search is given as what makes it for a page
 * (a limit and an offset), so that a page is asked for what it shows and the count for the whole.
 *
 * @implements AdapterInterface<Submission>
 *
 * @internal
 */
final readonly class SubmissionAdapter implements AdapterInterface
{
    /** @param Closure(int, int): SubmissionQuery $query Gives the search for a limit and an offset */
    public function __construct(private SubmissionService $submissions, private Closure $query)
    {
    }

    public function getNbResults(): int
    {
        return max(0, $this->submissions->countSubmissions(($this->query)(1, 0)));
    }

    public function getSlice(int $offset, int $length): iterable
    {
        return $this->submissions->findSubmissions(($this->query)($length, $offset))->items;
    }
}
