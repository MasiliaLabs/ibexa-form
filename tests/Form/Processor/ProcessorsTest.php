<?php

declare(strict_types=1);

namespace Masilia\IbexaForm\Tests\Form\Processor;

use Ibexa\Contracts\Core\Repository\PermissionResolver;
use Ibexa\Core\MVC\Symfony\SiteAccess;
use Ibexa\Core\MVC\Symfony\SiteAccess\SiteAccessServiceInterface;
use Ibexa\Core\Repository\Values\User\UserReference;
use League\Flysystem\Filesystem;
use League\Flysystem\Local\LocalFilesystemAdapter;
use Masilia\Contracts\IbexaForm\Definition\Confirmation;
use Masilia\Contracts\IbexaForm\Definition\FormDefinition;
use Masilia\Contracts\IbexaForm\Definition\FormField;
use Masilia\Contracts\IbexaForm\Definition\Step;
use Masilia\Contracts\IbexaForm\Submission\Answer;
use Masilia\IbexaForm\Form\ActionDispatcher\SubmissionDispatcher;
use Masilia\IbexaForm\Form\Processor\ConfirmationProcessor;
use Masilia\IbexaForm\Form\Processor\GuardProcessor;
use Masilia\IbexaForm\Form\Processor\StoreSubmissionProcessor;
use Masilia\IbexaForm\Form\RedirectAfterSubmission;
use Masilia\IbexaForm\Form\SubmissionRateLimiter;
use Masilia\IbexaForm\Form\TooManySubmissions;
use Masilia\IbexaForm\Tests\Support\ArrayConfigResolver;
use Masilia\IbexaForm\Tests\Support\InMemorySubmissionService;
use Masilia\IbexaForm\Tests\Support\SubmittedForm;
use Masilia\IbexaForm\Tests\Support\TestForms;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

final class ProcessorsTest extends TestCase
{
    private TestForms $forms;
    private InMemorySubmissionService $submissions;
    private Filesystem $files;
    private string $directory;
    private RequestStack $requests;

    protected function setUp(): void
    {
        $this->forms = new TestForms();
        $this->submissions = new InMemorySubmissionService();
        $this->directory = sys_get_temp_dir().'/masilia_form_test_'.bin2hex(random_bytes(4));
        $this->files = new Filesystem(new LocalFilesystemAdapter($this->directory));
        $this->requests = new RequestStack();
    }

    protected function tearDown(): void
    {
        $this->files->deleteDirectory('');
        @rmdir($this->directory);
    }

    private function store(?int $userId = null, bool $anonymous = false, array $settings = []): StoreSubmissionProcessor
    {
        $permissions = $this->createMock(PermissionResolver::class);
        $permissions->method('getCurrentUserReference')->willReturn(new UserReference($anonymous ? 10 : ($userId ?? 14)));
        $siteAccesses = $this->createMock(SiteAccessServiceInterface::class);
        $siteAccesses->method('getCurrent')->willReturn(new SiteAccess('site'));

        return new StoreSubmissionProcessor(
            $this->forms->kinds(),
            $this->submissions,
            $this->files,
            $siteAccesses,
            $permissions,
            new ArrayConfigResolver(['anonymous_user_id' => 10]),
            ArrayConfigResolver::settings($settings),
        );
    }

    private function upload(string $content = "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF"): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'ffb');
        self::assertIsString($path);
        file_put_contents($path, $content);

        return new UploadedFile($path, 'my cv.pdf', null, null, true);
    }

    /** @return list<string> */
    private function written(): array
    {
        return array_map(static fn ($item): string => $item->path(), iterator_to_array($this->files->listContents('', true)->filter(static fn ($item): bool => $item->isFile())));
    }

    // ---- the guard

    public function testAnHonestFormIsLeftToTheNextProcessors(): void
    {
        $sent = SubmittedForm::send($this->forms, SubmittedForm::definition(), ['f_name' => 'Ada']);
        $guard = new GuardProcessor(new SubmissionRateLimiter(ArrayConfigResolver::settings()), $this->requests);

        $guard->onSubmit($sent->event);

        self::assertFalse($sent->event->hasPayload(GuardProcessor::PAYLOAD_SKIP));
    }

    public function testAFormWhoseHoneypotIsFilledIsSetAside(): void
    {
        $sent = SubmittedForm::send($this->forms, SubmittedForm::definition(), ['f_name' => 'Ada'], 'http://spam.example');
        $guard = new GuardProcessor(new SubmissionRateLimiter(ArrayConfigResolver::settings()), $this->requests);

        $guard->onSubmit($sent->event);

        self::assertTrue($sent->event->hasPayload(GuardProcessor::PAYLOAD_SKIP));
    }

    public function testAVisitorWhoSendsTooManyIsStopped(): void
    {
        $this->requests->push(Request::create('/contact', 'POST', server: ['REMOTE_ADDR' => '10.0.0.9']));
        $guard = new GuardProcessor(
            new SubmissionRateLimiter(ArrayConfigResolver::settings(['rate_limit.limit' => 1, 'rate_limit.interval' => '1 minute']), new ArrayAdapter()),
            $this->requests,
        );
        $sent = SubmittedForm::send($this->forms, SubmittedForm::definition(), ['f_name' => 'Ada']);

        $guard->onSubmit($sent->event);

        $this->expectException(TooManySubmissions::class);

        $guard->onSubmit($sent->event);
    }

    // ---- keeping the submission

    public function testTheAnswersAreKeptInTheOrderOfTheQuestionsWithoutTheTextBetweenThem(): void
    {
        $sent = SubmittedForm::send($this->forms, SubmittedForm::definition(), ['f_name' => 'Ada', 'f_mail' => 'ada@example.org']);

        $this->store(userId: 14)->onSubmit($sent->event);

        $answers = $sent->event->getPayload(StoreSubmissionProcessor::PAYLOAD_ANSWERS);
        self::assertSame(['f_name', 'f_mail', 'f_cv'], array_map(static fn (Answer $a): string => $a->fieldId, $answers));
        self::assertSame('Ada', $answers[0]->value);
        self::assertNull($answers[2]->value, 'no file sent');

        $kept = $sent->event->getPayload(StoreSubmissionProcessor::PAYLOAD_SUBMISSION);
        self::assertSame($kept, $this->submissions->kept[0]);
        self::assertSame([42, 7, 'eng-GB', 3, 'site', 14], [$kept->contentId, $kept->fieldDefinitionId, $kept->languageCode, $kept->versionNo, $kept->siteaccess, $kept->userId]);
    }

    public function testTheAntispamQuestionIsNotAnAnswer(): void
    {
        $definition = new FormDefinition(
            [new Step('s1')],
            [new FormField('f_name', 'text', 's1', 'Name', required: true), new FormField('f_robot', 'antispam', 's1', 'Anti-spam')],
        );
        $sent = SubmittedForm::send($this->forms, $definition, ['f_name' => 'Ada', 'f_robot' => 'a solution']);

        $this->store(userId: 14)->onSubmit($sent->event);

        $answers = $sent->event->getPayload(StoreSubmissionProcessor::PAYLOAD_ANSWERS);
        self::assertSame(['f_name'], array_map(static fn (Answer $a): string => $a->fieldId, $answers));
    }

    public function testAVisitorWhoIsNotLoggedInHasNoUser(): void
    {
        $sent = SubmittedForm::send($this->forms, SubmittedForm::definition(), ['f_name' => 'Ada']);

        $this->store(anonymous: true)->onSubmit($sent->event);

        self::assertNull($this->submissions->kept[0]->userId);
    }

    public function testAFormThatDoesNotKeepItsSubmissionsStillGivesItsAnswers(): void
    {
        $sent = SubmittedForm::send($this->forms, SubmittedForm::definition(store: false), ['f_name' => 'Ada']);

        $this->store()->onSubmit($sent->event);

        self::assertSame([], $this->submissions->kept);
        self::assertFalse($sent->event->hasPayload(StoreSubmissionProcessor::PAYLOAD_SUBMISSION));
        self::assertSame('Ada', $sent->event->getPayload(StoreSubmissionProcessor::PAYLOAD_ANSWERS)[0]->value);
    }

    public function testAFileIsWrittenUnderANameOfOursAndTheAnswerKnowsWhere(): void
    {
        $sent = SubmittedForm::send($this->forms, SubmittedForm::definition(), ['f_name' => 'Ada', 'f_cv' => $this->upload()]);

        $this->store()->onSubmit($sent->event);

        $cv = $sent->event->getPayload(StoreSubmissionProcessor::PAYLOAD_ANSWERS)[2]->value;
        self::assertSame('my cv.pdf', $cv['name']);
        self::assertMatchesRegularExpression('#^42/\d{8}/[0-9a-f]{24}\.pdf$#', $cv['path']);
        self::assertSame([$cv['path']], $this->written());
        self::assertStringStartsWith('%PDF', $this->files->read($cv['path']));
        self::assertSame($cv, $this->submissions->kept[0]->answers[2]->value);
    }

    public function testFilesAreNotKeptWhenTheSubmissionCannotBe(): void
    {
        $this->submissions->fails = true;
        $sent = SubmittedForm::send($this->forms, SubmittedForm::definition(), ['f_name' => 'Ada', 'f_cv' => $this->upload()]);

        try {
            $this->store()->onSubmit($sent->event);
            self::fail('the submission cannot be kept');
        } catch (RuntimeException) {
        }

        self::assertSame([], $this->written(), 'the file that was written for it is deleted');
    }

    public function testNothingIsKeptForAFormARobotFilled(): void
    {
        $sent = SubmittedForm::send($this->forms, SubmittedForm::definition(), ['f_name' => 'Ada', 'f_cv' => $this->upload()], 'spam');
        $sent->event->setPayload(GuardProcessor::PAYLOAD_SKIP, true);

        $this->store()->onSubmit($sent->event);

        self::assertSame([], $this->submissions->kept);
        self::assertSame([], $this->written());
        self::assertFalse($sent->event->hasPayload(StoreSubmissionProcessor::PAYLOAD_ANSWERS));
    }

    // ---- a form that is only mailed: its files are written only to go with the mail

    private function mailed(array $recipients): FormDefinition
    {
        return new FormDefinition(
            [new Step('s1')],
            [new FormField('f_name', 'text', 's1', 'Name'), new FormField('f_cv', 'file', 's1', 'CV')],
            store: false,
            notifications: new \Masilia\Contracts\IbexaForm\Definition\Notifications($recipients),
        );
    }

    public function testAFileOfAFormThatIsOnlyMailedIsWrittenWhenSomeoneIsToldOfIt(): void
    {
        $sent = SubmittedForm::send($this->forms, $this->mailed(['staff@example.org']), ['f_name' => 'Ada', 'f_cv' => $this->upload()]);

        $this->store()->onSubmit($sent->event);

        self::assertCount(1, $this->written());
        self::assertNotNull($sent->event->getPayload(StoreSubmissionProcessor::PAYLOAD_ANSWERS)[1]->value['path']);
    }

    public function testAFileOfAFormThatIsOnlyMailedToNobodyIsNeverWritten(): void
    {
        $sent = SubmittedForm::send($this->forms, $this->mailed([]), ['f_name' => 'Ada', 'f_cv' => $this->upload()]);

        $this->store()->onSubmit($sent->event);

        self::assertSame([], $this->written(), 'no row would say it is there: nothing would ever delete it');
        $cv = $sent->event->getPayload(StoreSubmissionProcessor::PAYLOAD_ANSWERS)[1]->value;
        self::assertSame('my cv.pdf', $cv['name'], 'it is still named');
        self::assertNull($cv['path']);
    }

    public function testAFileTooLargeToBeAttachedIsNotWrittenForAFormThatIsOnlyMailed(): void
    {
        $sent = SubmittedForm::send($this->forms, $this->mailed(['staff@example.org']), ['f_name' => 'Ada', 'f_cv' => $this->upload()]);

        // the site attaches nothing above 0 MB: the file could only be thrown away after the mail
        $this->store(settings: ['mail.attach_max_size' => 0])->onSubmit($sent->event);

        self::assertSame([], $this->written());
    }

    public function testAFileOfAKeptSubmissionIsAlwaysWrittenWhateverItsSize(): void
    {
        $sent = SubmittedForm::send($this->forms, SubmittedForm::definition(), ['f_name' => 'Ada', 'f_cv' => $this->upload()]);

        $this->store(settings: ['mail.attach_max_size' => 0])->onSubmit($sent->event);

        self::assertCount(1, $this->written());
    }

    // ---- the confirmation

    private function confirmation(?UrlGeneratorInterface $urls = null): ConfirmationProcessor
    {
        return new ConfirmationProcessor($this->requests, $urls ?? $this->createStub(UrlGeneratorInterface::class));
    }

    private function sentWith(Confirmation $confirmation): SubmittedForm
    {
        return SubmittedForm::send($this->forms, SubmittedForm::definition(over: new FormDefinition(
            [new Step('s1')],
            [new FormField('f_name', 'text', 's1', 'Name')],
            confirmation: $confirmation,
        )), ['f_name' => 'Ada']);
    }

    public function testTheVisitorComesBackToTheFormWithItsMessage(): void
    {
        $main = Request::create('/contact?utm=1', 'POST');
        $this->requests->push($main);
        $sent = $this->sentWith(new Confirmation(Confirmation::MESSAGE, 'Thank you'));

        $this->confirmation()->onSubmit($sent->event);

        self::assertSame('/contact?utm=1&masilia_form_sent=42-7#masilia-form-42-7', $main->attributes->get(RedirectAfterSubmission::ATTRIBUTE));
    }

    public function testTheVisitorIsSentToThePageTheEditorChose(): void
    {
        $main = Request::create('/contact', 'POST');
        $this->requests->push($main);
        $urls = $this->createMock(UrlGeneratorInterface::class);
        $urls->expects(self::once())->method('generate')->with('ibexa.url.alias', ['locationId' => 99])->willReturn('/thank-you');
        $sent = $this->sentWith(new Confirmation(Confirmation::LOCATION, locationId: 99));

        $this->confirmation($urls)->onSubmit($sent->event);

        self::assertSame('/thank-you', $main->attributes->get(RedirectAfterSubmission::ATTRIBUTE));
    }

    public function testAPageThatIsGoneBringsTheVisitorBackToTheFormInstead(): void
    {
        $main = Request::create('/contact', 'POST');
        $this->requests->push($main);
        $urls = $this->createMock(UrlGeneratorInterface::class);
        $urls->method('generate')->willThrowException(new RuntimeException('no route'));
        $sent = $this->sentWith(new Confirmation(Confirmation::LOCATION, locationId: 99));

        $this->confirmation($urls)->onSubmit($sent->event);

        self::assertSame('/contact?masilia_form_sent=42-7#masilia-form-42-7', $main->attributes->get(RedirectAfterSubmission::ATTRIBUTE));
    }

    public function testTheProcessorsRunInTheOrderOfTheirPriority(): void
    {
        $subscribed = [];
        foreach ([GuardProcessor::class, StoreSubmissionProcessor::class, ConfirmationProcessor::class] as $class) {
            $subscribed[$class] = $class::getSubscribedEvents()[SubmissionDispatcher::EVENT][1];
        }

        self::assertSame([100, 50, 10], array_values($subscribed));
        self::assertTrue(new EventDispatcher() instanceof EventDispatcher);
    }
}
