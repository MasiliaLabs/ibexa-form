<?php

declare(strict_types=1);

namespace Masilia\IbexaForm\Tests\Submission;

use DateTimeImmutable;
use Ibexa\Contracts\Core\Repository\ContentService;
use Ibexa\Contracts\Core\Repository\PermissionResolver;
use Ibexa\Contracts\Core\Repository\Values\Content\ContentInfo;
use Ibexa\Core\Base\Exceptions\NotFoundException;
use Ibexa\Core\Base\Exceptions\UnauthorizedException;
use Masilia\Contracts\IbexaForm\Event\SubmissionCreatedEvent;
use Masilia\Contracts\IbexaForm\Event\SubmissionDeletedEvent;
use Masilia\Contracts\IbexaForm\Submission\Answer;
use Masilia\Contracts\IbexaForm\Submission\Submission;
use Masilia\Contracts\IbexaForm\Submission\SubmissionCreateStruct;
use Masilia\Contracts\IbexaForm\Submission\SubmissionQuery;
use Masilia\IbexaForm\Submission\PermissionAwareSubmissionService;
use Masilia\IbexaForm\Tests\Support\TestDatabase;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Stringable;
use Symfony\Component\EventDispatcher\EventDispatcher;

final class PermissionAwareSubmissionServiceTest extends TestCase
{
    private TestDatabase $db;
    private PermissionResolver&MockObject $permissions;
    private ContentService&MockObject $contents;
    private EventDispatcher $events;
    /** @var list<object> */
    private array $dispatched = [];

    protected function setUp(): void
    {
        $this->db = new TestDatabase();
        $this->permissions = $this->createMock(PermissionResolver::class);
        $this->contents = $this->createMock(ContentService::class);
        $this->events = new EventDispatcher();
        $this->events->addListener(SubmissionCreatedEvent::class, fn (object $event) => $this->dispatched[] = $event);
        $this->events->addListener(SubmissionDeletedEvent::class, fn (object $event) => $this->dispatched[] = $event);
    }

    private function service(): PermissionAwareSubmissionService
    {
        return new PermissionAwareSubmissionService($this->db->handler, $this->permissions, $this->contents, $this->events);
    }

    private function submit(int $contentId = 42): Submission
    {
        return $this->db->handler->create(new SubmissionCreateStruct($contentId, 7, 'eng-GB', 1, 'site', null, [new Answer('f', 'text', 'F', 'x')]));
    }

    /** The user has the policy with no limitation. */
    private function unrestricted(): void
    {
        $this->permissions->method('hasAccess')->willReturn(true);
        $this->permissions->expects(self::never())->method('canUser');
        $this->contents->expects(self::never())->method('loadContentInfo');
    }

    /**
     * The user has the policy, limited: the limitations are asked on the content, and these are the answers.
     *
     * @param array<string, bool> $answers By "module/function"
     */
    private function limited(array $answers, int $contentId = 42): void
    {
        $this->permissions->method('hasAccess')->willReturn([['limitation' => 'Subtree']]);
        $this->contents->method('loadContentInfo')->willReturnCallback(static fn (int $id): ContentInfo => new ContentInfo(['id' => $id]));
        $this->permissions->method('canUser')->willReturnCallback(
            static fn (string $module, string $function, $info): bool => ($answers[$module.'/'.$function] ?? false) && $info->id === $contentId,
        );
    }

    public function testAVisitorSendingAFormNeedsNoRightAndTheSubmissionIsAnnounced(): void
    {
        $this->permissions->expects(self::never())->method('hasAccess');
        $this->permissions->expects(self::never())->method('canUser');

        $submission = $this->service()->createSubmission(new SubmissionCreateStruct(42, 7, 'eng-GB', 1, 'site', null, [new Answer('f', 'text', 'F', 'x')]));

        self::assertGreaterThan(0, $submission->id);
        self::assertCount(1, $this->dispatched);
        self::assertInstanceOf(SubmissionCreatedEvent::class, $this->dispatched[0]);
        self::assertSame($submission->id, $this->dispatched[0]->submission->id);
    }

    public function testSomeoneWithTheUnlimitedPolicyReadsEverything(): void
    {
        $this->unrestricted();
        $submission = $this->submit();

        self::assertSame($submission->id, $this->service()->loadSubmission($submission->id)->id);
        self::assertSame(1, $this->service()->findSubmissions(SubmissionQuery::forForm(42))->totalCount);
        self::assertSame(1, $this->service()->countSubmissions(SubmissionQuery::forForm(42)));
        self::assertSame(1, $this->service()->findSubmissions(new SubmissionQuery())->totalCount, 'a query on no content in particular too');
    }

    public function testALimitedPolicyReadsTheFormsItCoversAndCanReadTheContentOf(): void
    {
        $this->limited(['masilia_form/read_submissions' => true, 'content/read' => true]);
        $this->submit();

        self::assertSame(1, $this->service()->findSubmissions(SubmissionQuery::forForm(42))->totalCount);
    }

    public function testALimitedPolicyThatDoesNotCoverTheFormIsRefused(): void
    {
        $this->limited(['masilia_form/read_submissions' => false, 'content/read' => true]);
        $this->submit();

        $this->expectException(UnauthorizedException::class);

        $this->service()->findSubmissions(SubmissionQuery::forForm(42));
    }

    public function testTheRightToReadTheSubmissionsIsNotTheRightToReadTheContent(): void
    {
        $this->limited(['masilia_form/read_submissions' => true, 'content/read' => false]);
        $this->submit();

        $this->expectException(UnauthorizedException::class);

        $this->service()->countSubmissions(SubmissionQuery::forForm(42));
    }

    public function testALimitedPolicyIsRefusedAQueryThatDoesNotSayWhichForm(): void
    {
        $this->limited(['masilia_form/read_submissions' => true, 'content/read' => true]);
        $this->submit();

        $this->expectException(UnauthorizedException::class);

        $this->service()->findSubmissions(new SubmissionQuery());
    }

    public function testAQueryWidenedAfterTheFactIsChecked(): void
    {
        // the user may read the form 42, not the form 43: widening the query does not widen the right
        $this->limited(['masilia_form/read_submissions' => true, 'content/read' => true], 42);
        $this->submit(43);
        $query = SubmissionQuery::forForm(42);
        $query->setQuery(new \Ibexa\Contracts\CoreSearch\Values\Query\Criterion\FieldValueCriterion(SubmissionQuery::FIELD_CONTENT_ID, 43));

        $this->expectException(UnauthorizedException::class);

        $this->service()->findSubmissions($query);
    }

    public function testAContentThatIsGoneIsNotSpokenForByALimitedPolicy(): void
    {
        $this->permissions->method('hasAccess')->willReturn([['limitation' => 'Subtree']]);
        $this->contents->method('loadContentInfo')->willThrowException(new NotFoundException('content', 42));

        $this->expectException(UnauthorizedException::class);

        $this->service()->findSubmissions(SubmissionQuery::forForm(42));
    }

    public function testNoPolicyAtAllIsRefused(): void
    {
        $this->permissions->method('hasAccess')->willReturn(false);
        $this->contents->method('loadContentInfo')->willReturnCallback(static fn (int $id): ContentInfo => new ContentInfo(['id' => $id]));
        $this->permissions->method('canUser')->willReturn(false);
        $submission = $this->submit();

        $this->expectException(UnauthorizedException::class);

        $this->service()->loadSubmission($submission->id);
    }

    public function testASubmissionThatDoesNotExistIsNotFound(): void
    {
        $this->unrestricted();

        $this->expectException(NotFoundException::class);

        $this->service()->loadSubmission(999);
    }

    public function testASubmissionIsDeletedAndAnnouncedWithWhatWasStored(): void
    {
        $this->unrestricted();
        $submission = $this->submit();

        $this->service()->deleteSubmission($submission);

        self::assertNull($this->db->handler->load($submission->id));
        self::assertCount(1, $this->dispatched);
        self::assertInstanceOf(SubmissionDeletedEvent::class, $this->dispatched[0]);
        self::assertSame('x', $this->dispatched[0]->submission->answers[0]->value);
    }

    public function testADeletionIsCheckedOnTheContentThatIsStoredNotTheOneTheCallerClaims(): void
    {
        // the user may delete the submissions of the form 42; the submission 'forged' says it is of the form 42, but it is of the form 43
        $this->limited(['masilia_form/delete_submissions' => true, 'content/read' => true], 42);
        $real = $this->submit(43);
        $forged = new Submission($real->id, 42, 7, 'eng-GB', 1, 'site', null, $real->created);

        try {
            $this->service()->deleteSubmission($forged);
            self::fail('the stored submission is of a form the user may not touch');
        } catch (UnauthorizedException) {
        }

        self::assertNotNull($this->db->handler->load($real->id), 'nothing was deleted');
    }

    public function testDeletingASubmissionThatDoesNotExistIsNotFound(): void
    {
        $this->unrestricted();
        $ghost = new Submission(999, 42, 7, 'eng-GB', 1, 'site', null, new DateTimeImmutable());

        $this->expectException(NotFoundException::class);

        $this->service()->deleteSubmission($ghost);
    }

    public function testTheSubmissionsOfADeletedContentGoWithoutAskingAnyRightAndAreAnnouncedOneByOne(): void
    {
        $this->permissions->expects(self::never())->method('hasAccess');
        $this->permissions->expects(self::never())->method('canUser');
        $this->submit(42);
        $this->submit(42);
        $this->submit(42);
        $other = $this->submit(43);

        $count = $this->service()->deleteSubmissionsOf(new ContentInfo(['id' => 42]));

        self::assertSame(3, $count);
        self::assertSame(0, $this->db->handler->count(SubmissionQuery::forForm(42)));
        self::assertNotNull($this->db->handler->load($other->id));
        self::assertCount(3, $this->dispatched);
        self::assertContainsOnlyInstancesOf(SubmissionDeletedEvent::class, $this->dispatched);
        self::assertSame(0, $this->service()->deleteSubmissionsOf(new ContentInfo(['id' => 999])));
    }

    public function testAListenerThatFailsDoesNotUndoASubmissionThatIsStored(): void
    {
        $this->events->addListener(SubmissionCreatedEvent::class, static function (): never {
            throw new RuntimeException('a listener of a project is broken');
        });
        $logger = new class extends \Psr\Log\AbstractLogger {
            /** @var list<string> */
            public array $errors = [];

            public function log($level, string|Stringable $message, array $context = []): void
            {
                $this->errors[] = $level.': '.$message;
            }
        };

        $service = new PermissionAwareSubmissionService($this->db->handler, $this->permissions, $this->contents, $this->events, $logger);
        $submission = $service->createSubmission(new SubmissionCreateStruct(42, 7, 'eng-GB', 3, 'site', null, [new Answer('f', 'text', 'Name', 'Ada')]));

        self::assertSame($submission->id, $this->db->handler->load($submission->id)?->id, 'the row is there, and the caller is not told of an error');
        self::assertCount(1, $logger->errors);
        self::assertStringContainsString('the submission '.$submission->id.' is kept', $logger->errors[0]);
        self::assertStringContainsString('a listener of a project is broken', $logger->errors[0]);
    }
}
