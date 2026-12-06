<?php

declare(strict_types=1);

namespace Masilia\IbexaForm\Tests\Controller;

use Ibexa\ContentForms\Event\FormActionEvent;
use Ibexa\Contracts\Core\Repository\ContentService;
use Ibexa\Contracts\Core\Repository\Values\Content\Content;
use Ibexa\Contracts\Core\Repository\Values\ContentType\ContentType;
use Ibexa\Core\Base\Exceptions\NotFoundException;
use Ibexa\Core\Base\Exceptions\UnauthorizedException;
use Ibexa\Core\Repository\Values\ContentType\FieldDefinition;
use Masilia\Bundle\IbexaForm\Controller\FormController;
use Masilia\Contracts\IbexaForm\Definition\FormDefinition;
use Masilia\Contracts\IbexaForm\Definition\FormField;
use Masilia\Contracts\IbexaForm\Definition\Step;
use Masilia\IbexaForm\FieldType\Form\Value;
use Masilia\IbexaForm\Form\ActionDispatcher\SubmissionDispatcher;
use Masilia\IbexaForm\Form\TooManySubmissions;
use Masilia\IbexaForm\Settings\FormSettings;
use Masilia\IbexaForm\Tests\Support\ArrayConfigResolver;
use Masilia\IbexaForm\Tests\Support\TestForms;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Translation\Translator;
use Throwable;
use Twig\Environment;
use Twig\Loader\ArrayLoader;

final class FormControllerTest extends TestCase
{
    private ContentService&MockObject $contents;
    private RequestStack $requests;
    private TestForms $forms;
    /** @var list<mixed>|null What loadContent was asked */
    private ?array $loaded = null;
    /** @var list<FormActionEvent> The submissions that were handed to the processors */
    private array $dispatched = [];
    private ?Throwable $failWith = null;

    protected function setUp(): void
    {
        $this->contents = $this->createMock(ContentService::class);
        $this->requests = new RequestStack();
        $this->forms = new TestForms();
    }

    private function definition(): FormDefinition
    {
        return new FormDefinition([new Step('s1')], [new FormField('f_name', 'text', 's1', 'Name', required: true)]);
    }

    /** The content has a field "form" of the type given, holding the value. */
    private function content(string $fieldType = 'masilia_form', mixed $value = null, ?FieldDefinition $definition = null): void
    {
        $type = $this->createMock(ContentType::class);
        $type->method('getFieldDefinition')->willReturnCallback(
            static fn (string $identifier): ?FieldDefinition => $identifier === 'form' ? ($definition ?? new FieldDefinition(['id' => 7, 'fieldTypeIdentifier' => $fieldType])) : null,
        );
        $content = $this->createMock(Content::class);
        $content->method('getContentType')->willReturn($type);
        $content->method('getFieldValue')->willReturn($value ?? new Value($this->definition()));
        $this->contents->method('loadContent')->willReturnCallback(function (mixed ...$arguments) use ($content): Content {
            $this->loaded = $arguments;

            return $content;
        });
    }

    private function controller(?FormSettings $settings = null): FormController
    {
        $twig = new Environment(new ArrayLoader([
            FormController::TEMPLATE => '{{ anchor }}|{{ sent ? "sent" : (form.vars.submitted ? "submitted" : "fresh") }}|{{ theme }}{% for error in form.vars.errors %}|error:{{ error.message }}{% endfor %}',
        ]));

        $events = new EventDispatcher();
        $events->addListener(SubmissionDispatcher::EVENT, function (FormActionEvent $event): void {
            $this->dispatched[] = $event;
            if ($this->failWith !== null) {
                throw $this->failWith;
            }
        });
        $dispatcher = new SubmissionDispatcher();
        $dispatcher->setEventDispatcher($events);

        return new FormController($this->contents, $this->forms->factory, $settings ?? ArrayConfigResolver::settings(), $this->requests, $twig, $dispatcher, new Translator('en'));
    }

    /** The page is the main request; the block is drawn in a sub-request, as render(controller()) does. */
    private function page(Request $main): void
    {
        $this->requests->push($main);
        $this->requests->push(Request::create('/_fragment?path=whatever'));
    }

    public function testTheFormIsDrawnWithItsAnchorAndItsTheme(): void
    {
        $this->content();
        $this->page(Request::create('/contact'));

        $html = $this->controller()->viewAction(42, 3, 'form', 'eng-GB')->getContent();

        self::assertSame('masilia-form-42-7|fresh|'.FormSettings::DEFAULT_FORM_THEME, $html);
    }

    public function testTheContentIsLoadedInTheLanguageAndTheVersionOfTheField(): void
    {
        $this->content();
        $this->page(Request::create('/contact'));

        $this->controller()->viewAction(42, 3, 'form', 'fre-FR');

        self::assertSame([42, ['fre-FR'], 3], array_slice($this->loaded ?? [], 0, 3));
    }

    public function testAFormThatWasSentIsSaidSoByTheAddressOfThePage(): void
    {
        $this->content();
        $this->page(Request::create('/contact?masilia_form_sent=42-7'));

        self::assertStringContainsString('|sent|', $this->controller()->viewAction(42, 3, 'form', 'eng-GB')->getContent());
    }

    public function testAnotherFormThatWasSentIsNotMine(): void
    {
        $this->content();
        $this->page(Request::create('/contact?masilia_form_sent=42-8'));

        self::assertStringContainsString('|fresh|', $this->controller()->viewAction(42, 3, 'form', 'eng-GB')->getContent());
    }

    public function testWhatIsSentIsReadInTheMainRequestNotInTheFragment(): void
    {
        $this->content();
        $main = Request::create('/contact', 'POST', ['mf_42_7' => ['f_name' => 'Ada', '_token' => $this->forms->token()]]);
        $this->page($main);

        $this->controller()->viewAction(42, 3, 'form', 'eng-GB');

        // the fragment is a GET with nothing in it: the form is still seen as sent, and handed on
        self::assertCount(1, $this->dispatched);
    }

    public function testTheFormOfAnotherPlaceIsNotSubmittedByWhatThisOneSent(): void
    {
        $this->content();
        $this->page(Request::create('/contact', 'POST', ['mf_42_8' => ['f_name' => 'Ada']]));

        self::assertStringContainsString('|fresh|', $this->controller()->viewAction(42, 3, 'form', 'eng-GB')->getContent());
    }

    public function testWhatTheVisitorMayNotReadIsNotThere(): void
    {
        $this->contents->method('loadContent')->willThrowException(new UnauthorizedException('content', 'read'));
        $this->page(Request::create('/contact'));

        $this->expectException(NotFoundHttpException::class);

        $this->controller()->viewAction(42, 3, 'form', 'eng-GB');
    }

    public function testAContentThatDoesNotExistIsNotThere(): void
    {
        $this->contents->method('loadContent')->willThrowException(new NotFoundException('content', 42));
        $this->page(Request::create('/contact'));

        $this->expectException(NotFoundHttpException::class);

        $this->controller()->viewAction(42, 3, 'form', 'eng-GB');
    }

    public function testAFieldThatIsNotAFormIsNotThere(): void
    {
        $this->content('ibexa_string');
        $this->page(Request::create('/contact'));

        $this->expectException(NotFoundHttpException::class);

        $this->controller()->viewAction(42, 3, 'form', 'eng-GB');
    }

    public function testAFieldThatDoesNotExistIsNotThere(): void
    {
        $this->content();
        $this->page(Request::create('/contact'));

        $this->expectException(NotFoundHttpException::class);

        $this->controller()->viewAction(42, 3, 'nope', 'eng-GB');
    }

    public function testAFormWithoutQuestionsDrawsNothing(): void
    {
        $this->content(value: new Value(new FormDefinition([new Step('s1')])));
        $this->page(Request::create('/contact'));

        self::assertSame('', $this->controller()->viewAction(42, 3, 'form', 'eng-GB')->getContent());
    }

    public function testASiteThatSwitchesTheFormsOffDrawsNothing(): void
    {
        $this->content();
        $this->page(Request::create('/contact'));

        self::assertSame('', $this->controller(ArrayConfigResolver::settings(['enabled' => false]))->viewAction(42, 3, 'form', 'eng-GB')->getContent());
    }

    public function testTheFormThemeOfTheSiteIsUsed(): void
    {
        $this->content();
        $this->page(Request::create('/contact'));

        $html = $this->controller(ArrayConfigResolver::settings(['form_theme' => '@ibexadesign/hub/form_theme.html.twig']))->viewAction(42, 3, 'form', 'eng-GB')->getContent();

        self::assertStringEndsWith('|@ibexadesign/hub/form_theme.html.twig', $html);
    }

    /** @param array<string, mixed> $fields */
    private function post(array $fields, string $name = 'mf_42_7'): void
    {
        $this->page(Request::create('/contact', 'POST', [$name => $fields + ['_token' => $this->forms->token()]]));
    }

    public function testAValidFormIsHandedToTheProcessors(): void
    {
        $this->content();
        $this->post(['f_name' => 'Ada']);

        $html = $this->controller()->viewAction(42, 3, 'form', 'eng-GB')->getContent();

        self::assertCount(1, $this->dispatched);
        self::assertSame(42, $this->dispatched[0]->getData()->context->contentId);
        self::assertSame('Ada', $this->dispatched[0]->getForm()->get('f_name')->getData());
        self::assertStringContainsString('|sent|', $html, 'what the page shows if the redirection does not replace it');
    }

    public function testAFormThatIsNotValidIsShownAgainAndKeptNowhere(): void
    {
        $this->content(value: new Value(new FormDefinition([new Step('s1')], [new FormField('f_name', 'text', 's1', 'Name', required: true)])));
        $this->post(['f_name' => '']);

        $html = $this->controller()->viewAction(42, 3, 'form', 'eng-GB')->getContent();

        self::assertSame([], $this->dispatched);
        self::assertStringContainsString('|submitted|', $html);
    }

    public function testAFormWithAForgedTokenIsNotHandedOn(): void
    {
        $this->content();
        $this->page(Request::create('/contact', 'POST', ['mf_42_7' => ['f_name' => 'Ada', '_token' => 'forged']]));

        $this->controller()->viewAction(42, 3, 'form', 'eng-GB');

        self::assertSame([], $this->dispatched);
    }

    public function testAFormThatCarriesMoreThanTheSiteAllowsIsNotReadAndTheVisitorIsTold(): void
    {
        $this->content();
        $this->post(['f_name' => 'Ada', 'x1' => '1', 'x2' => '2', 'x3' => '3']);

        // the form has 3 questions (the text between them is not one) and room for two more values: the honeypot and the token
        $html = $this->controller(ArrayConfigResolver::settings(['limits.max_fields' => 1]))->viewAction(42, 3, 'form', 'eng-GB')->getContent();

        self::assertStringContainsString('|fresh|', $html, 'what was sent is not read into the form');
        self::assertStringContainsString('|error:form.error.too_large', (string) $html, 'a fragment cannot answer 400: the form is drawn again and says it');
        self::assertSame([], $this->dispatched);
    }

    public function testAValueLongerThanTheSiteAllowsIsNotReadAndTheVisitorIsTold(): void
    {
        $this->content();
        $this->post(['f_name' => str_repeat('a', 51)]);

        $html = $this->controller(ArrayConfigResolver::settings(['limits.max_length' => 50]))->viewAction(42, 3, 'form', 'eng-GB')->getContent();

        self::assertStringContainsString('|error:form.error.too_large', (string) $html);
        self::assertSame([], $this->dispatched);
    }

    public function testALineBreakSentAsCrLfIsOneCharacter(): void
    {
        $this->content();
        // 30 lines of 49 characters: 1499 once each break is counted as one, 1528 as two
        $text = implode("\r\n", array_fill(0, 30, str_repeat('a', 49)));
        $this->post(['f_name' => $text]);

        $html = $this->controller(ArrayConfigResolver::settings(['limits.max_length' => 1499]))->viewAction(42, 3, 'form', 'eng-GB')->getContent();

        self::assertStringNotContainsString('error:', (string) $html);
        self::assertStringContainsString('|submitted|', (string) $html);
    }

    public function testAQuestionThatAllowsMoreThanTheSiteDoesIsLetThroughUpToItsOwnLimit(): void
    {
        $this->content('masilia_form', new Value(new FormDefinition([new Step('s1')], [new FormField('f_name', 'textarea', 's1', 'Message', settings: ['maxLength' => 200])])));
        $this->post(['f_name' => str_repeat('a', 120)]);

        $html = $this->controller(ArrayConfigResolver::settings(['limits.max_length' => 100]))->viewAction(42, 3, 'form', 'eng-GB')->getContent();

        self::assertStringNotContainsString('error:form.error.too_large', (string) $html);
    }

    public function testWhatIsNotPostedAsAFormIsRefused(): void
    {
        $this->content();
        $this->page(Request::create('/contact', 'POST', ['mf_42_7' => 'not an array']));

        $this->expectException(BadRequestHttpException::class);

        $this->controller()->viewAction(42, 3, 'form', 'eng-GB');
    }

    public function testAVisitorWhoSendsTooManyIsToldInTheFormAndKeepsWhatWasTyped(): void
    {
        $this->content();
        $this->post(['f_name' => 'Ada']);
        $this->failWith = new TooManySubmissions(150);

        $html = (string) $this->controller()->viewAction(42, 3, 'form', 'eng-GB')->getContent();

        // 150 seconds: told in minutes, rounded up; the form is drawn again with its values, and the page is not a 429 (a fragment cannot be)
        self::assertStringContainsString('|submitted|', $html);
        self::assertStringContainsString('|error:form.error.too_many', $html);
    }
}
