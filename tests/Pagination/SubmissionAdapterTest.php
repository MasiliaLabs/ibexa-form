<?php

declare(strict_types=1);

namespace Masilia\IbexaFormBuilder\Tests\Pagination;

use Ibexa\Contracts\Core\Repository\ContentService;
use Ibexa\Contracts\Core\Repository\PermissionResolver;
use Masilia\Contracts\IbexaFormBuilder\Submission\Answer;
use Masilia\Contracts\IbexaFormBuilder\Submission\SubmissionCreateStruct;
use Masilia\Contracts\IbexaFormBuilder\Submission\SubmissionQuery;
use Masilia\IbexaFormBuilder\Pagination\SubmissionAdapter;
use Masilia\IbexaFormBuilder\Submission\PermissionAwareSubmissionService;
use Masilia\IbexaFormBuilder\Tests\Support\TestDatabase;
use Pagerfanta\Pagerfanta;
use PHPUnit\Framework\TestCase;
use Symfony\Component\EventDispatcher\EventDispatcher;

final class SubmissionAdapterTest extends TestCase
{
    private function service(TestDatabase $db): PermissionAwareSubmissionService
    {
        $permissions = $this->createMock(PermissionResolver::class);
        $permissions->method('hasAccess')->willReturn(true);

        return new PermissionAwareSubmissionService($db->handler, $permissions, $this->createMock(ContentService::class), new EventDispatcher());
    }

    public function testThePagerWalksTheWholeListOnePageAtATime(): void
    {
        $db = new TestDatabase();
        $service = $this->service($db);
        for ($day = 1; $day <= 7; ++$day) {
            $db->clock()->at(sprintf('2026-06-%02d 10:00:00 UTC', $day));
            $service->createSubmission(new SubmissionCreateStruct(42, 7, 'eng-GB', 1, 'site', null, [new Answer('f', 'text', 'F', (string) $day)]));
        }

        $pager = new Pagerfanta(new SubmissionAdapter($service, static fn (int $limit, int $offset): SubmissionQuery => SubmissionQuery::forForm(42, 7, null, null, null, $limit, $offset)));
        $pager->setMaxPerPage(3);

        self::assertSame(7, $pager->getNbResults());
        self::assertSame(3, $pager->getNbPages());
        $seen = [];
        for ($page = 1; $page <= 3; ++$page) {
            $pager->setCurrentPage($page);
            foreach ($pager->getCurrentPageResults() as $submission) {
                $seen[] = $submission->answers[0]->value;
            }
        }
        self::assertSame(['7', '6', '5', '4', '3', '2', '1'], $seen, 'the latest first, every one once');
    }

    public function testTheCountDoesNotDependOnThePage(): void
    {
        $db = new TestDatabase();
        $service = $this->service($db);
        $service->createSubmission(new SubmissionCreateStruct(42, 7, 'eng-GB', 1, 'site', null, []));
        $limits = [];

        $adapter = new SubmissionAdapter($service, static function (int $limit, int $offset) use (&$limits): SubmissionQuery {
            $limits[] = [$limit, $offset];

            return SubmissionQuery::forForm(42, 7, null, null, null, $limit, $offset);
        });

        self::assertSame(1, $adapter->getNbResults());
        self::assertSame([[1, 0]], $limits, 'a count asks for one row: it counts, it does not read the page');
    }
}
