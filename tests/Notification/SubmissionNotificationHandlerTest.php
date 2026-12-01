<?php

declare(strict_types=1);

namespace Masilia\IbexaFormBuilder\Tests\Notification;

use Ibexa\Contracts\Core\Repository\ContentService;
use Ibexa\Contracts\Core\Repository\NotificationService;
use Ibexa\Contracts\Core\Repository\Repository;
use Ibexa\Contracts\Core\Repository\Values\Content\ContentInfo;
use Ibexa\Contracts\Core\Repository\Values\Notification\CreateStruct;
use League\Flysystem\Filesystem;
use League\Flysystem\Local\LocalFilesystemAdapter;
use Masilia\IbexaFormBuilder\Notification\MessageProvider;
use Masilia\IbexaFormBuilder\Notification\SubmissionNotificationHandler;
use Masilia\IbexaFormBuilder\Notification\SubmissionNotificationMessage;
use Masilia\IbexaFormBuilder\Tests\Support\ArrayConfigResolver;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use RuntimeException;
use Stringable;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\RawMessage;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;
use Twig\Loader\ArrayLoader;

final class SubmissionNotificationHandlerTest extends TestCase
{
    private Filesystem $files;
    private string $directory;
    /** @var list<Email> */
    private array $mails = [];
    private bool $mailFails = false;
    /** @var list<CreateStruct> */
    private array $notifications = [];
    private bool $notificationFails = false;
    /** @var list<string> */
    private array $logged = [];

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir().'/masilia_form_handler_'.bin2hex(random_bytes(4));
        $this->files = new Filesystem(new LocalFilesystemAdapter($this->directory));
    }

    protected function tearDown(): void
    {
        $this->files->deleteDirectory('');
        @rmdir($this->directory);
    }

    private function handler(string $design = 'standard', ?string $configured = null): SubmissionNotificationHandler
    {
        $mailer = $this->createMock(MailerInterface::class);
        $mailer->method('send')->willReturnCallback(function (RawMessage $mail): void {
            if ($this->mailFails) {
                throw new RuntimeException('the mail server is down');
            }
            \assert($mail instanceof Email);
            $this->mails[] = $mail;
        });

        $twig = new Environment(new ArrayLoader([
            '@'.$design.'/'.SubmissionNotificationHandler::TEMPLATE => ($design === 'standard' ? '' : 'NAME={{ mail.name }} ').'{{ copy ? "COPY" : "TO STAFF" }} {{ subject }}{% if not copy %}: {% for a in answers %}{{ a.label }}={{ a.value is iterable ? "(list)" : a.value }};{% endfor %}{% endif %}',
        ]));

        $translator = $this->createMock(TranslatorInterface::class);
        $translator->method('trans')->willReturnCallback(static fn (string $id, array $parameters = []): string => strtr($id, $parameters).($parameters !== [] ? '['.implode(',', $parameters).']' : ''));

        $notificationService = $this->createMock(NotificationService::class);
        $notificationService->method('createNotification')->willReturnCallback(function (CreateStruct $struct) {
            if ($this->notificationFails) {
                throw new RuntimeException('the notification table is gone');
            }
            $this->notifications[] = $struct;

            return $this->createStub(\Ibexa\Contracts\Core\Repository\Values\Notification\Notification::class);
        });
        $contentService = $this->createMock(ContentService::class);
        $contentService->method('loadContentInfo')->willReturn(new ContentInfo(['id' => 42, 'ownerId' => 14, 'mainLocationId' => 99, 'name' => 'Contact form']));

        $repository = $this->createMock(Repository::class);
        $repository->method('getContentService')->willReturn($contentService);
        $repository->method('getNotificationService')->willReturn($notificationService);
        $repository->method('sudo')->willReturnCallback(static fn (callable $callback) => $callback($repository));

        $logger = new class($this) extends AbstractLogger {
            public function __construct(private readonly SubmissionNotificationHandlerTest $test)
            {
            }

            public function log($level, string|Stringable $message, array $context = []): void
            {
                $this->test->logged((string) $message);
            }
        };

        return new SubmissionNotificationHandler($mailer, $twig, $this->files, $repository, $translator, $logger, new ArrayConfigResolver($configured === '' ? [] : ['design' => $configured ?? $design]), ArrayConfigResolver::settings($design === 'standard' ? [] : ['mail.tokens.name' => 'Site of '.$design]));
    }

    /** @internal for the logger of the test */
    public function logged(string $message): void
    {
        $this->logged[] = $message;
    }

    /** @param list<array{fieldId: string, kind: string, label: string, value: mixed}>|null $answers */
    private function message(
        array $recipients = ['staff@example.org'],
        bool $copy = false,
        ?string $replyTo = 'ada@example.org',
        bool $admin = false,
        bool $kept = true,
        ?array $answers = null,
        string $subject = 'New message',
    ): SubmissionNotificationMessage {
        return new SubmissionNotificationMessage(
            42,
            7,
            'eng-GB',
            5,
            $answers ?? [['fieldId' => 'f_name', 'kind' => 'text', 'label' => 'Name', 'value' => 'Ada']],
            $recipients,
            $subject,
            $replyTo,
            $copy,
            'forms@example.org',
            1024 * 1024,
            $admin,
            $kept,
        );
    }

    /** @return array{fieldId: string, kind: string, label: string, value: mixed} */
    private function fileAnswer(string $path, int $size, string $content = 'x'): array
    {
        $this->files->write($path, $content);

        return ['fieldId' => 'f_cv', 'kind' => 'file', 'label' => 'CV', 'value' => ['name' => 'cv.pdf', 'size' => $size, 'type' => 'application/pdf', 'path' => $path]];
    }

    public function testThePeopleTheFormNamesAreWrittenTo(): void
    {
        ($this->handler())($this->message());

        self::assertCount(1, $this->mails);
        $mail = $this->mails[0];
        self::assertSame('staff@example.org', $mail->getTo()[0]->getAddress());
        self::assertSame('forms@example.org', $mail->getFrom()[0]->getAddress());
        self::assertSame('ada@example.org', $mail->getReplyTo()[0]->getAddress());
        self::assertSame('New message', $mail->getSubject());
        self::assertSame('TO STAFF New message: Name=Ada;', $mail->getHtmlBody());
        self::assertSame('Name: Ada', $mail->getTextBody());
    }

    public function testASubjectTheEditorLeftEmptyIsReplacedByTheDefaultOne(): void
    {
        ($this->handler())($this->message(subject: ''));

        self::assertSame('mail.subject', $this->mails[0]->getSubject());
    }

    public function testTheVisitorGetsACopyWhenTheFormSaysSo(): void
    {
        ($this->handler())($this->message(copy: true));

        self::assertCount(2, $this->mails);
        self::assertSame('ada@example.org', $this->mails[1]->getTo()[0]->getAddress());
        self::assertSame('COPY New message', $this->mails[1]->getHtmlBody());
        self::assertSame([], $this->mails[1]->getAttachments());
    }

    public function testNoReplyToWithoutAnAddress(): void
    {
        ($this->handler())($this->message(replyTo: null));

        self::assertSame([], $this->mails[0]->getReplyTo());
    }

    public function testTheAnswersOfAllKindsAreWrittenInThePlainText(): void
    {
        $answers = [
            ['fieldId' => 'a', 'kind' => 'number', 'label' => 'Count', 'value' => 3],
            ['fieldId' => 'b', 'kind' => 'checkbox', 'label' => 'Accept', 'value' => true],
            ['fieldId' => 'c', 'kind' => 'checkboxes', 'label' => 'Topics', 'value' => ['x', 'y']],
            ['fieldId' => 'd', 'kind' => 'text', 'label' => 'Empty', 'value' => null],
            ['fieldId' => 'e', 'kind' => 'file', 'label' => 'CV', 'value' => ['name' => 'cv.pdf', 'size' => 3, 'type' => 'application/pdf', 'path' => null]],
        ];

        ($this->handler())($this->message(answers: $answers));

        self::assertSame("Count: 3\nAccept: yes\nTopics: x, y\nEmpty: \nCV: cv.pdf", $this->mails[0]->getTextBody());
    }

    public function testAFileUpToTheLimitIsAttachedAndALargerOneIsOnlyNamed(): void
    {
        $answers = [$this->fileAnswer('42/a.pdf', 100, 'small-file'), $this->fileAnswer('42/b.pdf', 5 * 1024 * 1024, 'big')];
        $answers[1]['fieldId'] = 'f_big';

        ($this->handler())($this->message(answers: $answers));

        $attachments = $this->mails[0]->getAttachments();
        self::assertCount(1, $attachments);
        self::assertSame('cv.pdf', $attachments[0]->getFilename());
        self::assertSame('small-file', $attachments[0]->getBody());
    }

    public function testAFileThatIsGoneIsLeftOut(): void
    {
        $answers = [$this->fileAnswer('42/a.pdf', 100)];
        $this->files->delete('42/a.pdf');

        ($this->handler())($this->message(answers: $answers));

        self::assertSame([], $this->mails[0]->getAttachments());
    }

    public function testTheFilesOfASubmissionThatIsNotKeptGoOnceItIsTold(): void
    {
        $answers = [$this->fileAnswer('42/a.pdf', 100)];

        ($this->handler())($this->message(answers: $answers, kept: false));

        self::assertCount(1, $this->mails[0]->getAttachments());
        self::assertFalse($this->files->fileExists('42/a.pdf'));
    }

    public function testTheFilesOfAKeptSubmissionStay(): void
    {
        $answers = [$this->fileAnswer('42/a.pdf', 100)];

        ($this->handler())($this->message(answers: $answers, kept: true));

        self::assertTrue($this->files->fileExists('42/a.pdf'));
    }

    public function testAMailThatFailsLetsTheQueueTryAgainWithItsFilesStillThere(): void
    {
        $this->mailFails = true;
        $answers = [$this->fileAnswer('42/a.pdf', 100)];

        try {
            ($this->handler())($this->message(answers: $answers, kept: false, admin: true));
            self::fail('the mail server is down');
        } catch (RuntimeException) {
        }

        self::assertSame([], $this->notifications, 'the admin is told once the mail is sent, not before: a second try would tell twice');
        self::assertTrue($this->files->fileExists('42/a.pdf'), 'the second try attaches it: the file goes only once the mail has been sent');

        $this->mailFails = false;
        ($this->handler())($this->message(answers: $answers, kept: false, admin: true));

        self::assertCount(1, $this->mails[0]->getAttachments());
        self::assertFalse($this->files->fileExists('42/a.pdf'));
    }

    public function testTheOwnerOfTheFormIsToldInTheAdminWithTheNativeSystemNotification(): void
    {
        ($this->handler())($this->message(admin: true));

        self::assertCount(1, $this->notifications);
        $struct = $this->notifications[0];
        self::assertSame(14, $struct->ownerId);
        self::assertSame('system', $struct->type);
        self::assertSame('notification.admin.subject', $struct->data['subject']);
        self::assertStringContainsString('Contact form', $struct->data['content']);
        self::assertSame('ibexa.content.view', $struct->data['route_name']);
        self::assertSame(['contentId' => 42, 'locationId' => 99, '_fragment' => 'ibexa-tab-location-view-masilia-form-submissions'], $struct->data['route_params'], 'the view of the content, at the tab of the submissions');
    }

    public function testTheAdminIsNotToldUnlessTheSiteAsksForIt(): void
    {
        ($this->handler())($this->message(admin: false));

        self::assertSame([], $this->notifications);
    }

    public function testANotificationThatFailsIsLoggedAndDoesNotMakeTheQueueSendTheMailAgain(): void
    {
        $this->notificationFails = true;

        ($this->handler())($this->message(admin: true));

        self::assertCount(1, $this->mails);
        self::assertCount(1, $this->logged);
        self::assertStringContainsString('could not be notified in the admin', $this->logged[0]);
    }

    public function testNobodyToWriteToIsNoMail(): void
    {
        ($this->handler())($this->message(recipients: [], replyTo: null, admin: true));

        self::assertSame([], $this->mails);
        self::assertCount(1, $this->notifications);
    }

    public function testTheNotificationsTravelThroughTheQueueOfIbexa(): void
    {
        self::assertSame([SubmissionNotificationMessage::class], iterator_to_array((new MessageProvider())->getHandledClasses(), false));
    }

    public function testTheMessageNamesTheFilesItCarries(): void
    {
        $message = $this->message(answers: [$this->fileAnswer('42/a.pdf', 1), ['fieldId' => 'x', 'kind' => 'text', 'label' => 'X', 'value' => 'y']]);

        self::assertSame(['42/a.pdf'], $message->files());
    }

    public function testTheMailIsRenderedInTheNamespaceOfTheDesignOfTheSiteaccessWithTheTokensOfTheSite(): void
    {
        // the template exists under @mattcch only: the handler does not use @ibexadesign (which a worker remembers from its first message)
        ($this->handler('mattcch'))($this->message());

        self::assertStringStartsWith('NAME=Site of mattcch TO STAFF', (string) $this->mails[0]->getHtmlBody());
    }

    public function testTheCopyIsTheSameTemplateAskedForACopy(): void
    {
        ($this->handler('mattcch'))($this->message(copy: true));

        self::assertStringStartsWith('NAME=Site of mattcch COPY', (string) $this->mails[1]->getHtmlBody());
    }

    public function testASiteaccessWithoutADesignHasTheDesignStandard(): void
    {
        // the templates exist under @standard only: nothing configured is not a namespace that does not exist
        ($this->handler('standard', ''))($this->message());

        self::assertStringStartsWith('TO STAFF', (string) $this->mails[0]->getHtmlBody());
    }
}
