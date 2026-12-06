<?php

declare(strict_types=1);

namespace Masilia\IbexaForm\Tests\Notification;

use Ibexa\Contracts\Core\Repository\ContentService;
use Ibexa\Contracts\Core\Repository\NotificationService;
use Ibexa\Contracts\Core\Repository\Repository;
use Ibexa\Contracts\Core\Repository\Values\Content\ContentInfo;
use Ibexa\Contracts\Core\Repository\Values\Notification\CreateStruct;
use League\Flysystem\Filesystem;
use League\Flysystem\Local\LocalFilesystemAdapter;
use Masilia\IbexaForm\Mail\MailTexts;
use Masilia\IbexaForm\Notification\MessageProvider;
use Masilia\IbexaForm\Notification\SubmissionNotificationHandler;
use Masilia\IbexaForm\Notification\SubmissionNotificationMessage;
use Masilia\IbexaForm\Settings\MailSettings;
use Masilia\IbexaForm\Tests\Support\ArrayConfigResolver;
use Masilia\IbexaForm\Tests\Support\BuildsMailLook;
use Masilia\IbexaForm\Tests\Support\InMemoryMailSettingsStore;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use RuntimeException;
use Stringable;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\RawMessage;
use Symfony\Component\Translation\LocaleSwitcher;
use Symfony\Contracts\Translation\LocaleAwareInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;
use Twig\Loader\ArrayLoader;

final class SubmissionNotificationHandlerTest extends TestCase
{
    use BuildsMailLook;

    private Filesystem $files;
    private string $directory;
    /** @var list<Email> */
    private array $mails = [];
    private bool $mailFails = false;
    /** @var string|null the address that the mail server refuses, whoever else it is sent to */
    private ?string $refuses = null;
    /** @var list<CreateStruct> */
    private array $notifications = [];
    private bool $notificationFails = false;
    /** @var list<string> */
    private array $logged = [];
    /** @var list<string> the locales the translator was given, in order, the last one being the one it is left with */
    private array $locales = [];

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

    /**
     * @param array<string, string> $tokens the `mail.tokens` of the site in the config
     * @param MailSettings|null     $stored what the admin set: the form is then sent on the site of these settings (example_group, siteaccess example)
     */
    private function handler(array $tokens = [], ?MailSettings $stored = null): SubmissionNotificationHandler
    {
        $mailer = $this->createMock(MailerInterface::class);
        $mailer->method('send')->willReturnCallback(function (RawMessage $mail): void {
            if ($this->mailFails) {
                throw new RuntimeException('the mail server is down');
            }
            \assert($mail instanceof Email);
            if ($this->refuses !== null && $mail->getTo()[0]->getAddress() === $this->refuses) {
                throw new RuntimeException('the mail server refuses '.$this->refuses);
            }
            $this->mails[] = $mail;
        });

        $twig = new Environment(new ArrayLoader([
            '@ibexadesign/'.SubmissionNotificationHandler::TEMPLATE => 'NAME={{ mail.name }} TO STAFF {{ subject }}: {% for a in answers %}{{ a.label }}={{ a.value is iterable ? "(list)" : a.value }};{% endfor %}{{ texts|length ? " TEXTS=" ~ texts|join("|") : "" }}',
            '@ibexadesign/'.SubmissionNotificationHandler::RECAP_TEMPLATE => 'NAME={{ mail.name }} RECAP {{ subject }}',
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

        $config = array_combine(array_map(static fn (string $key): string => 'mail.tokens.'.$key, array_keys($tokens)), $tokens);
        $site = $stored === null ? null : $this->site($stored->site);
        $recorder = new class($this) implements LocaleAwareInterface {
            private string $locale = 'en';

            public function __construct(private readonly SubmissionNotificationHandlerTest $test)
            {
            }

            public function setLocale(string $locale): void
            {
                $this->locale = $locale;
                $this->test->localeSet($locale);
            }

            public function getLocale(): string
            {
                return $this->locale;
            }
        };

        return new SubmissionNotificationHandler(
            $mailer,
            $twig,
            $this->files,
            $repository,
            $translator,
            $logger,
            ArrayConfigResolver::settings($config),
            $this->mailLook(new InMemoryMailSettingsStore(...($stored === null ? [] : [$stored])), $config),
            $this->siteLocator($site === null ? [] : [$site], $site === null ? null : 'example'),
            new MailTexts($this->localeConverter()),
            new LocaleSwitcher('en', [$recorder]),
        );
    }

    /** @internal for the translator of the test */
    public function localeSet(string $locale): void
    {
        $this->locales[] = $locale;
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
        string $language = 'eng-GB',
    ): SubmissionNotificationMessage {
        return new SubmissionNotificationMessage(
            42,
            7,
            $language,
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
        self::assertSame('NAME= TO STAFF New message: Name=Ada;', $mail->getHtmlBody());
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
        self::assertSame('NAME= RECAP New message', $this->mails[1]->getHtmlBody());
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

    public function testACopyThatFailsDoesNotMakeTheQueueTellTheTeamAgain(): void
    {
        $this->refuses = 'ada@example.org';

        // the team is written to first; once it is told, a failure of the copy must not make the queue try the whole message again
        ($this->handler())($this->message(copy: true, admin: true));

        self::assertCount(1, $this->mails, 'the team was told, once');
        self::assertSame(['staff@example.org'], array_map(static fn ($address): string => $address->getAddress(), $this->mails[0]->getTo()));
        self::assertCount(1, $this->notifications, 'and the owner of the form, who comes after the mails');
        self::assertCount(1, $this->logged);
        self::assertStringContainsString('The copy of the submission to ada@example.org could not be sent', $this->logged[0]);
    }

    public function testACopyThatIsTheOnlyMailAndFailsMakesTheQueueTryAgain(): void
    {
        $this->refuses = 'ada@example.org';

        $this->expectException(RuntimeException::class);

        // nobody else was told: trying again can only help
        ($this->handler())($this->message(recipients: [], copy: true));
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

    public function testTheMailsAreRenderedThroughTheDesignEngineWithTheTokensOfTheSite(): void
    {
        ($this->handler(['name' => 'Example Site']))($this->message(copy: true));

        self::assertStringStartsWith('NAME=Example Site TO STAFF', (string) $this->mails[0]->getHtmlBody());
        self::assertStringStartsWith('NAME=Example Site RECAP', (string) $this->mails[1]->getHtmlBody());
    }

    public function testTheMailsAreWrittenInTheLanguageOfTheFormAndTheWorkerIsLeftAsItWas(): void
    {
        ($this->handler())($this->message(language: 'fre-FR'));

        self::assertSame(['fr_FR', 'en'], $this->locales, 'the language of the form while the mails are made, then the one of the worker again');
    }

    public function testALanguageIbexaDoesNotKnowIsWrittenInEnglish(): void
    {
        ($this->handler())($this->message(language: 'xxx-XX'));

        self::assertSame(['en', 'en'], $this->locales);
    }

    public function testWhatTheAdminSetForTheSiteOfTheFormIsInTheMails(): void
    {
        $stored = new MailSettings('example_group', ['name' => 'From the admin'], ['en' => ['copyright' => '© Example Site', 'tagline' => 'Together'], 'fr' => ['copyright' => '© Example Site — Rabat']]);

        ($this->handler(['name' => 'From the config'], $stored))($this->message(language: 'fre-FR', copy: true));

        self::assertSame('NAME=From the admin TO STAFF New message: Name=Ada; TEXTS=Together|© Example Site — Rabat', $this->mails[0]->getHtmlBody(), 'the admin before the config, the language of the form before English');
        self::assertStringStartsWith('NAME=From the admin RECAP', (string) $this->mails[1]->getHtmlBody());
    }

    public function testASiteThatSetNothingKeepsItsConfig(): void
    {
        ($this->handler(['name' => 'From the config']))($this->message());

        self::assertStringStartsWith('NAME=From the config TO STAFF', (string) $this->mails[0]->getHtmlBody());
    }
}
