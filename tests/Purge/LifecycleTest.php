<?php

declare(strict_types=1);

namespace Masilia\IbexaFormBuilder\Tests\Purge;

use DateTimeImmutable;
use Ibexa\Contracts\Core\Repository\Events\Content\DeleteContentEvent;
use Ibexa\Contracts\Core\Repository\Events\Trash\DeleteTrashItemEvent;
use Ibexa\Contracts\Core\Repository\Events\Trash\EmptyTrashEvent;
use Ibexa\Contracts\Core\Repository\Values\Content\ContentInfo;
use Ibexa\Contracts\Core\Repository\Values\Content\Trash\TrashItemDeleteResult;
use Ibexa\Contracts\Core\Repository\Values\Content\Trash\TrashItemDeleteResultList;
use Ibexa\Core\Repository\Values\Content\TrashItem;
use League\Flysystem\Filesystem;
use League\Flysystem\Local\LocalFilesystemAdapter;
use Masilia\Contracts\IbexaFormBuilder\Event\SubmissionDeletedEvent;
use Masilia\Contracts\IbexaFormBuilder\Submission\Answer;
use Masilia\Contracts\IbexaFormBuilder\Submission\Submission;
use Masilia\Contracts\IbexaFormBuilder\Submission\SubmissionCreateStruct;
use Masilia\Contracts\IbexaFormBuilder\Submission\SubmissionQuery;
use Masilia\IbexaFormBuilder\EventListener\ContentDeletedSubscriber;
use Masilia\IbexaFormBuilder\EventListener\FilesCleanupSubscriber;
use Masilia\IbexaFormBuilder\Purge\SubmissionPurger;
use Masilia\IbexaFormBuilder\Tests\Support\InMemorySubmissionService;
use Masilia\IbexaFormBuilder\Tests\Support\TestDatabase;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\EventDispatcher\EventDispatcher;

final class LifecycleTest extends TestCase
{
    // ---- the content goes

    private function removing(): InMemorySubmissionService
    {
        return new class extends InMemorySubmissionService {
            /** @var list<int> */
            public array $forgotten = [];

            public function deleteSubmissionsOf(ContentInfo $contentInfo): int
            {
                $this->forgotten[] = $contentInfo->id;

                return 0;
            }
        };
    }

    private function deleted(int $contentId, bool $removed): TrashItemDeleteResult
    {
        return new TrashItemDeleteResult(['trashItemId' => 1, 'contentId' => $contentId, 'contentRemoved' => $removed]);
    }

    public function testASubmissionDoesNotOutliveTheContentThatIsDeleted(): void
    {
        $service = $this->removing();

        (new ContentDeletedSubscriber($service))->onContentDeleted(new DeleteContentEvent([4105], new ContentInfo(['id' => 42])));

        self::assertSame([42], $service->forgotten);
    }

    public function testAContentRemovedFromTheTrashTakesItsSubmissionsAndOneThatStaysDoesNot(): void
    {
        $service = $this->removing();
        $subscriber = new ContentDeletedSubscriber($service);

        $subscriber->onTrashItemDeleted(new DeleteTrashItemEvent($this->deleted(43, true), new TrashItem(['id' => 1])));
        $subscriber->onTrashItemDeleted(new DeleteTrashItemEvent($this->deleted(44, false), new TrashItem(['id' => 2])));

        self::assertSame([43], $service->forgotten, 'a content that has another location is not gone');
    }

    public function testEmptyingTheTrashDoesTheSameForEachItem(): void
    {
        $service = $this->removing();

        (new ContentDeletedSubscriber($service))->onTrashEmptied(new EmptyTrashEvent(new TrashItemDeleteResultList(['items' => [$this->deleted(50, true), $this->deleted(51, false), $this->deleted(52, true)]])));

        self::assertSame([50, 52], $service->forgotten);
    }

    public function testTheSubscriberListensToTheThreeWaysAContentGoes(): void
    {
        self::assertSame(
            [DeleteContentEvent::class, DeleteTrashItemEvent::class, EmptyTrashEvent::class],
            array_keys(ContentDeletedSubscriber::getSubscribedEvents()),
        );
    }

    // ---- the files go

    public function testTheFilesOfADeletedSubmissionGoWithIt(): void
    {
        $directory = sys_get_temp_dir().'/masilia_form_cleanup_'.bin2hex(random_bytes(4));
        $files = new Filesystem(new LocalFilesystemAdapter($directory));
        $files->write('42/a.pdf', 'x');
        $files->write('42/b.pdf', 'y');
        $files->write('42/keep.pdf', 'z');
        $submission = new Submission(1, 42, 7, 'eng-GB', 1, 'site', null, new DateTimeImmutable(), [
            new Answer('name', 'text', 'Name', 'Ada'),
            new Answer('cv', 'file', 'CV', ['name' => 'cv.pdf', 'size' => 1, 'type' => 'application/pdf', 'path' => '42/a.pdf']),
            new Answer('more', 'file', 'More', ['name' => 'b.pdf', 'size' => 1, 'type' => 'application/pdf', 'path' => '42/b.pdf']),
            new Answer('none', 'file', 'None', null),
            new Answer('gone', 'file', 'Gone', ['name' => 'x', 'size' => 1, 'type' => 'x', 'path' => '42/missing.pdf']),
        ]);

        (new FilesCleanupSubscriber($files, new NullLogger()))->onSubmissionDeleted(new SubmissionDeletedEvent($submission));

        self::assertFalse($files->fileExists('42/a.pdf'));
        self::assertFalse($files->fileExists('42/b.pdf'));
        self::assertTrue($files->fileExists('42/keep.pdf'), 'only the files of this submission');
        $files->deleteDirectory('');
        @rmdir($directory);
    }

    // ---- the time goes

    private function submit(TestDatabase $db, string $siteaccess, string $when): void
    {
        $db->clock()->at($when);
        $db->handler->create(new SubmissionCreateStruct(42, 7, 'eng-GB', 1, $siteaccess, null, [new Answer('f', 'text', 'F', 'x')]));
    }

    public function testTheSubmissionsOlderThanTheRetentionOfTheirSiteGoAndTheOthersStay(): void
    {
        $db = new TestDatabase();
        $this->submit($db, 'site', '2026-01-01 10:00:00 UTC');
        $this->submit($db, 'site', '2026-03-01 10:00:00 UTC');
        $this->submit($db, 'site', '2026-06-10 10:00:00 UTC');
        $this->submit($db, 'other', '2026-01-01 10:00:00 UTC');
        $db->clock()->at('2026-06-15 10:00:00 UTC');
        $deleted = [];
        $events = new EventDispatcher();
        $events->addListener(SubmissionDeletedEvent::class, static function (SubmissionDeletedEvent $event) use (&$deleted): void {
            $deleted[] = $event->submission->id;
        });

        $count = (new SubmissionPurger($db->handler, $events, $db->clock()))->purge('site', 90);

        self::assertSame(2, $count);
        self::assertCount(2, $deleted, 'each one is announced, so that its files go');
        self::assertSame(2, $db->handler->count(SubmissionQuery::forForm(42)), 'the recent one of the site, and the old one of the other site');
    }

    public function testADryRunCountsAndDeletesNothing(): void
    {
        $db = new TestDatabase();
        $this->submit($db, 'site', '2026-01-01 10:00:00 UTC');
        $this->submit($db, 'site', '2026-01-02 10:00:00 UTC');
        $db->clock()->at('2026-06-15 10:00:00 UTC');

        $count = (new SubmissionPurger($db->handler, new EventDispatcher(), $db->clock()))->purge('site', 30, dryRun: true);

        self::assertSame(2, $count);
        self::assertSame(2, $db->handler->count(SubmissionQuery::forForm(42)));
    }

    public function testMoreThanAPageIsPurged(): void
    {
        $db = new TestDatabase();
        for ($i = 0; $i < 250; ++$i) {
            $this->submit($db, 'site', '2026-01-01 10:00:00 UTC');
        }
        $db->clock()->at('2026-06-15 10:00:00 UTC');

        self::assertSame(250, (new SubmissionPurger($db->handler, new EventDispatcher(), $db->clock()))->purge('site', 30));
        self::assertSame(0, $db->handler->count(SubmissionQuery::forForm(42)));
    }

    public function testASubmissionOfTheLastDayOfTheRetentionStays(): void
    {
        $db = new TestDatabase();
        $this->submit($db, 'site', '2026-05-16 10:00:00 UTC');
        $db->clock()->at('2026-06-15 10:00:00 UTC');

        self::assertSame(0, (new SubmissionPurger($db->handler, new EventDispatcher(), $db->clock()))->purge('site', 30), '30 days before the 15th of June is the 16th of May, at the same time');
    }

    public function testAZeroOrNegativeRetentionIsOneDayAtLeast(): void
    {
        $db = new TestDatabase();
        $this->submit($db, 'site', '2026-06-15 09:00:00 UTC');
        $db->clock()->at('2026-06-15 10:00:00 UTC');

        self::assertSame(0, (new SubmissionPurger($db->handler, new EventDispatcher(), $db->clock()))->purge('site', 0), 'a mistake in a setting does not empty the table');
    }
}
