<?php

declare(strict_types=1);

namespace Masilia\IbexaForm\Tests\Form\Processor;

use DateTimeImmutable;
use Masilia\Contracts\IbexaForm\Definition\FormDefinition;
use Masilia\Contracts\IbexaForm\Definition\FormField;
use Masilia\Contracts\IbexaForm\Definition\Notifications;
use Masilia\Contracts\IbexaForm\Definition\Step;
use Masilia\Contracts\IbexaForm\Submission\Answer;
use Masilia\Contracts\IbexaForm\Submission\Submission;
use Masilia\IbexaForm\Form\Processor\GuardProcessor;
use Masilia\IbexaForm\Form\Processor\NotifyProcessor;
use Masilia\IbexaForm\Form\Processor\StoreSubmissionProcessor;
use Masilia\IbexaForm\Notification\SubmissionNotificationMessage;
use Masilia\IbexaForm\Tests\Support\ArrayConfigResolver;
use Masilia\IbexaForm\Tests\Support\SubmittedForm;
use Masilia\IbexaForm\Tests\Support\TestForms;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use RuntimeException;
use Stringable;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;

final class NotifyProcessorTest extends TestCase
{
    /** @var list<object> */
    private array $posted = [];
    /** @var list<string> */
    private array $logged = [];
    private bool $queueIsDown = false;
    private \League\Flysystem\Filesystem $files;
    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir().'/masilia_form_notify_'.bin2hex(random_bytes(4));
        $this->files = new \League\Flysystem\Filesystem(new \League\Flysystem\Local\LocalFilesystemAdapter($this->directory));
    }

    protected function tearDown(): void
    {
        $this->files->deleteDirectory('');
        @rmdir($this->directory);
    }

    private function processor(array $settings = []): NotifyProcessor
    {
        $bus = new readonly class($this) implements MessageBusInterface {
            public function __construct(private NotifyProcessorTest $test)
            {
            }

            public function dispatch(object $message, array $stamps = []): Envelope
            {
                $this->test->received($message);

                return new Envelope($message);
            }
        };
        $logger = new class($this) extends AbstractLogger {
            public function __construct(private readonly NotifyProcessorTest $test)
            {
            }

            public function log($level, string|Stringable $message, array $context = []): void
            {
                $this->test->logged((string) $message);
            }
        };

        return new NotifyProcessor($bus, ArrayConfigResolver::settings($settings), $logger, $this->files);
    }

    /** @internal for the bus of the test */
    public function received(object $message): void
    {
        if ($this->queueIsDown) {
            throw new RuntimeException('the queue is down');
        }
        $this->posted[] = $message;
    }

    /** @internal for the logger of the test */
    public function logged(string $message): void
    {
        $this->logged[] = $message;
    }

    private function sent(?Notifications $notifications = null, bool $skip = false, bool $antispam = false): SubmittedForm
    {
        $definition = new FormDefinition(
            [new Step('s1')],
            [new FormField('f_name', 'text', 's1', 'Name'), new FormField('f_mail', 'email', 's1', 'E-mail'), ...($antispam ? [new FormField('f_robot', 'antispam', 's1', 'Anti-spam')] : [])],
            notifications: $notifications ?? new Notifications(['staff@example.org'], 'New message', 'f_mail', true),
        );
        $sent = SubmittedForm::send(new TestForms(), $definition, ['f_name' => 'Ada', 'f_mail' => 'ada@example.org']);
        $sent->event->setPayload(StoreSubmissionProcessor::PAYLOAD_ANSWERS, [
            new Answer('f_name', 'text', 'Name', 'Ada'),
            new Answer('f_mail', 'email', 'E-mail', 'ada@example.org'),
        ]);
        $sent->event->setPayload(StoreSubmissionProcessor::PAYLOAD_SUBMISSION, new Submission(5, 42, 7, 'eng-GB', 3, 'site', null, new DateTimeImmutable(), []));
        if ($skip) {
            $sent->event->setPayload(GuardProcessor::PAYLOAD_SKIP, true);
        }

        return $sent;
    }

    public function testTheMessageHasWhatTheWorkerNeeds(): void
    {
        $this->processor(['from_address' => 'forms@example.org', 'mail.attach_max_size' => 2, 'admin_notification' => true, 'rate_limit.limit' => 5, 'rate_limit.interval' => '1 minute'])->onSubmit($this->sent()->event);

        self::assertCount(1, $this->posted);
        $message = $this->posted[0];
        self::assertInstanceOf(SubmissionNotificationMessage::class, $message);
        self::assertSame([42, 7, 'eng-GB', 5], [$message->contentId, $message->fieldDefinitionId, $message->languageCode, $message->submissionId]);
        self::assertSame(['staff@example.org'], $message->recipients);
        self::assertSame('New message', $message->subject);
        self::assertSame('ada@example.org', $message->replyTo);
        self::assertTrue($message->copyToSubmitter);
        self::assertSame('forms@example.org', $message->from);
        self::assertSame(2 * 1024 * 1024, $message->attachMaxSize);
        self::assertTrue($message->adminNotification);
        self::assertTrue($message->kept);
        self::assertSame(
            [['fieldId' => 'f_name', 'kind' => 'text', 'label' => 'Name', 'value' => 'Ada'], ['fieldId' => 'f_mail', 'kind' => 'email', 'label' => 'E-mail', 'value' => 'ada@example.org']],
            $message->answers,
        );
    }

    public function testAFormARobotFilledTellsNobody(): void
    {
        $this->processor()->onSubmit($this->sent(skip: true)->event);

        self::assertSame([], $this->posted);
    }

    public function testNothingIsPostedWhenThereIsNobodyToTell(): void
    {
        $this->processor()->onSubmit($this->sent(new Notifications())->event);

        self::assertSame([], $this->posted);
    }

    public function testTheAdminAloneIsReasonEnough(): void
    {
        $this->processor(['admin_notification' => true])->onSubmit($this->sent(new Notifications())->event);

        self::assertCount(1, $this->posted);
    }

    public function testACopyNeedsAnAddressThatIsOne(): void
    {
        $sent = $this->sent(new Notifications(copyToSubmitter: true, replyToField: 'f_name'));

        $this->processor()->onSubmit($sent->event);

        self::assertSame([], $this->posted, 'the answer to f_name is "Ada", not an address: nobody to write to');
    }

    public function testTheCopyIsNotSentWithoutSomethingThatStopsRobots(): void
    {
        // the copy writes to an address the visitor typed, with what the visitor typed: with nothing against robots, the site is a relay of spam
        $this->processor()->onSubmit($this->sent()->event);

        self::assertCount(1, $this->posted);
        self::assertSame(['staff@example.org'], $this->posted[0]->recipients, 'the team is told all the same');
        self::assertFalse($this->posted[0]->copyToSubmitter);
        self::assertCount(1, $this->logged);
        self::assertStringContainsString('The copy to the visitor is not sent', $this->logged[0]);
    }

    public function testTheCopyIsSentWhenTheFormHasTheAntispamQuestion(): void
    {
        $this->processor()->onSubmit($this->sent(antispam: true)->event);

        self::assertTrue($this->posted[0]->copyToSubmitter);
        self::assertSame([], $this->logged);
    }

    public function testTheCopyIsSentWhenTheSiteLimitsTheSubmissions(): void
    {
        $this->processor(['rate_limit.limit' => 5, 'rate_limit.interval' => '1 minute'])->onSubmit($this->sent()->event);

        self::assertTrue($this->posted[0]->copyToSubmitter);
    }

    public function testAQueueThatIsDownDoesNotFailTheVisitor(): void
    {
        $this->queueIsDown = true;

        $this->processor()->onSubmit($this->sent(antispam: true)->event);

        self::assertSame([], $this->posted);
        self::assertCount(1, $this->logged);
        self::assertStringContainsString('could not be handed to the queue', $this->logged[0]);
    }

    public function testASubmissionThatIsNotKeptSaysSo(): void
    {
        $sent = $this->sent();
        $sent->event->setPayload(StoreSubmissionProcessor::PAYLOAD_SUBMISSION, null);

        $this->processor()->onSubmit($sent->event);

        self::assertFalse($this->posted[0]->kept);
        self::assertNull($this->posted[0]->submissionId);
    }

    private function withAFile(SubmittedForm $sent, bool $kept): void
    {
        $this->files->write('42/a.pdf', 'x');
        $answers = $sent->event->getPayload(StoreSubmissionProcessor::PAYLOAD_ANSWERS);
        $answers[] = new Answer('f_cv', 'file', 'CV', ['name' => 'cv.pdf', 'size' => 1, 'type' => 'application/pdf', 'path' => '42/a.pdf']);
        $sent->event->setPayload(StoreSubmissionProcessor::PAYLOAD_ANSWERS, $answers);
        if (!$kept) {
            $sent->event->setPayload(StoreSubmissionProcessor::PAYLOAD_SUBMISSION, null);
        }
    }

    public function testTheFilesOfASubmissionNobodyIsToldOfAndNoRowKeepsAreDeleted(): void
    {
        $sent = $this->sent(new Notifications());
        $this->withAFile($sent, kept: false);

        $this->processor()->onSubmit($sent->event);

        self::assertSame([], $this->posted);
        self::assertFalse($this->files->fileExists('42/a.pdf'));
    }

    public function testTheFilesOfASubmissionTheQueueRefusedAndNoRowKeepsAreDeletedToo(): void
    {
        $this->queueIsDown = true;
        $sent = $this->sent();
        $this->withAFile($sent, kept: false);

        $this->processor()->onSubmit($sent->event);

        self::assertFalse($this->files->fileExists('42/a.pdf'));
    }

    public function testTheFilesOfASubmissionThatIsKeptStayWhateverHappensToTheMessage(): void
    {
        $this->queueIsDown = true;
        $sent = $this->sent();
        $this->withAFile($sent, kept: true);

        $this->processor()->onSubmit($sent->event);

        self::assertTrue($this->files->fileExists('42/a.pdf'));
    }

    public function testTheFilesOfASubmissionThatWasMessagedAreLeftToTheWorker(): void
    {
        $sent = $this->sent();
        $this->withAFile($sent, kept: false);

        $this->processor()->onSubmit($sent->event);

        self::assertCount(1, $this->posted);
        self::assertTrue($this->files->fileExists('42/a.pdf'), 'the worker deletes it once the mail is sent');
    }
}
