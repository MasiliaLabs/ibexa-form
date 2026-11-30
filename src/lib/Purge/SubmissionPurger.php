<?php

declare(strict_types=1);

namespace Masilia\IbexaFormBuilder\Purge;

use Ibexa\Contracts\CoreSearch\Values\Query\Criterion\FieldValueCriterion;
use Ibexa\Contracts\CoreSearch\Values\Query\Criterion\LogicalAnd;
use Ibexa\Contracts\CoreSearch\Values\Query\SortClause\FieldValueSortClause;
use Masilia\Contracts\IbexaFormBuilder\Event\SubmissionDeletedEvent;
use Masilia\Contracts\IbexaFormBuilder\Submission\SubmissionQuery;
use Masilia\IbexaFormBuilder\Persistence\SubmissionHandler;
use Psr\Clock\ClockInterface;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * Deletes the submissions of a site that are older than the time the site keeps them. It is a task of the system, not of a user: no
 * right is asked. Each submission is announced when it goes, so that its files go with it.
 *
 * @internal
 */
final readonly class SubmissionPurger
{
    private const int BATCH = 200;

    public function __construct(private SubmissionHandler $handler, private EventDispatcherInterface $events, private ClockInterface $clock)
    {
    }

    /**
     * @param string $siteaccess The submissions that were sent on this siteaccess
     * @param bool   $dryRun     Count what would go, delete nothing
     *
     * @return int How many submissions went (or would)
     */
    public function purge(string $siteaccess, int $days, bool $dryRun = false): int
    {
        $cutoff = $this->clock->now()->modify(sprintf('-%d days', max(1, $days)))->getTimestamp();
        $query = static fn (int $limit): SubmissionQuery => new SubmissionQuery(
            new LogicalAnd(
                new FieldValueCriterion(SubmissionQuery::FIELD_SITEACCESS, $siteaccess),
                new FieldValueCriterion(SubmissionQuery::FIELD_CREATED, $cutoff, FieldValueCriterion::COMPARISON_LT),
            ),
            [new FieldValueSortClause(SubmissionQuery::FIELD_ID)],
            $limit,
        );

        if ($dryRun) {
            return $this->handler->count($query(1));
        }

        $count = 0;
        // the page is always the first: what was read has been deleted
        while (($page = $this->handler->find($query(self::BATCH)))->items !== []) {
            foreach ($page->items as $submission) {
                $this->handler->delete($submission->id);
                $this->events->dispatch(new SubmissionDeletedEvent($submission));
                ++$count;
            }
        }

        return $count;
    }
}
