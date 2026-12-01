<?php

declare(strict_types=1);

namespace Masilia\IbexaFormBuilder\Tests\Controller;

use Ibexa\Contracts\Core\Repository\ContentService;
use Ibexa\Contracts\Core\Repository\LocationService;
use Ibexa\Contracts\Core\Repository\Values\Content\Content;
use Ibexa\Contracts\Core\Repository\Values\Content\Location;
use Ibexa\Contracts\Core\Repository\Values\ContentType\ContentType;
use Ibexa\Core\Base\Exceptions\NotFoundException;
use Ibexa\Core\Base\Exceptions\UnauthorizedException;
use Ibexa\Core\Repository\Values\ContentType\FieldDefinition;
use Masilia\Bundle\IbexaFormBuilder\Controller\PreviewController;
use Masilia\Contracts\IbexaFormBuilder\Definition\Confirmation;
use Masilia\Contracts\IbexaFormBuilder\Definition\FormDefinition;
use Masilia\Contracts\IbexaFormBuilder\Definition\FormField;
use Masilia\Contracts\IbexaFormBuilder\Definition\Step;
use Masilia\IbexaFormBuilder\FieldType\Form\Value;
use Masilia\IbexaFormBuilder\Tab\SubmissionsTab;
use Masilia\IbexaFormBuilder\Tests\Support\TestForms;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Twig\Environment;
use Twig\Loader\ArrayLoader;

final class PreviewControllerTest extends TestCase
{
    private ContentService&MockObject $contents;
    private LocationService&MockObject $locations;
    private TestForms $forms;

    protected function setUp(): void
    {
        $this->contents = $this->createMock(ContentService::class);
        $this->locations = $this->createMock(LocationService::class);
        $this->forms = new TestForms();
    }

    private function definition(?Confirmation $confirmation = null): FormDefinition
    {
        return new FormDefinition(
            [new Step('s1')],
            [new FormField('f_name', 'text', 's1', 'Name', required: true)],
            confirmation: $confirmation ?? new Confirmation(),
        );
    }

    private function content(string $fieldType = 'masilia_form', ?FormDefinition $definition = null): void
    {
        $type = $this->createMock(ContentType::class);
        $type->method('getFieldDefinition')->willReturnCallback(
            static fn (string $identifier): ?FieldDefinition => $identifier === 'form' ? new FieldDefinition(['id' => 7, 'fieldTypeIdentifier' => $fieldType]) : null,
        );
        $content = $this->createMock(Content::class);
        $content->method('getContentType')->willReturn($type);
        $content->method('getFieldValue')->willReturn(new Value($definition ?? $this->definition()));
        $this->contents->method('loadContent')->willReturn($content);
    }

    public function testTheFormIsDrawnDisabledAndWithoutAToken(): void
    {
        $this->content();
        $twig = new Environment(new ArrayLoader([PreviewController::TEMPLATE => '{{ form.vars.disabled ? "disabled" : "live" }}|{{ form._token is defined ? "token" : "no token" }}|{{ form.children|length }}']));
        $controller = new PreviewController($this->contents, $this->locations, $this->forms->factory, $twig);

        $html = $controller->previewAction(42, 3, 'form', 'eng-GB')->getContent();

        self::assertSame('disabled|no token|2', $html, 'the question and the honeypot the factory adds: the template does not draw the honeypot');
    }

    public function testAFieldThatIsNotAFormIsNotFound(): void
    {
        $this->content('ibexa_string');
        $controller = new PreviewController($this->contents, $this->locations, $this->forms->factory, new Environment(new ArrayLoader([])));

        $this->expectException(NotFoundHttpException::class);
        $controller->previewAction(42, 3, 'form', 'eng-GB');
    }

    public function testAContentTheUserMayNotReadIsNotFound(): void
    {
        $this->contents->method('loadContent')->willThrowException(new UnauthorizedException('content', 'read'));
        $controller = new PreviewController($this->contents, $this->locations, $this->forms->factory, new Environment(new ArrayLoader([])));

        $this->expectException(NotFoundHttpException::class);
        $controller->previewAction(42, 3, 'form', 'eng-GB');
    }

    public function testAFormWithNoQuestionGivesAnEmptyResponse(): void
    {
        $this->content('masilia_form', new FormDefinition());
        $controller = new PreviewController($this->contents, $this->locations, $this->forms->factory, new Environment(new ArrayLoader([])));

        self::assertSame('', $controller->previewAction(42, 3, 'form', 'eng-GB')->getContent());
    }

    public function testThePageOfTheConfirmationIsGivenToTheTemplateWhenTheUserMayRead(): void
    {
        $this->content('masilia_form', $this->definition(new Confirmation(Confirmation::LOCATION, '', 99)));
        $location = $this->createMock(Location::class);
        $this->locations->method('loadLocation')->with(99)->willReturn($location);
        $twig = new Environment(new ArrayLoader([PreviewController::TEMPLATE => '{{ confirmation_target is null ? "none" : "page" }}|{{ submissions_fragment }}']));

        $html = (new PreviewController($this->contents, $this->locations, $this->forms->factory, $twig))->previewAction(42, 3, 'form', 'eng-GB')->getContent();

        self::assertSame('page|'.SubmissionsTab::URI_FRAGMENT, $html);
    }

    public function testAPageThatIsGoneOrNotReadableIsJustNotShown(): void
    {
        $this->content('masilia_form', $this->definition(new Confirmation(Confirmation::LOCATION, '', 99)));
        $this->locations->method('loadLocation')->willThrowException(new NotFoundException('location', 99));
        $twig = new Environment(new ArrayLoader([PreviewController::TEMPLATE => '{{ confirmation_target is null ? "none" : "page" }}']));

        $html = (new PreviewController($this->contents, $this->locations, $this->forms->factory, $twig))->previewAction(42, 3, 'form', 'eng-GB')->getContent();

        self::assertSame('none', $html);
    }

    public function testAMessageConfirmationHasNoPageToLookUp(): void
    {
        $this->content();
        $this->locations->expects(self::never())->method('loadLocation');
        $twig = new Environment(new ArrayLoader([PreviewController::TEMPLATE => 'ok']));

        (new PreviewController($this->contents, $this->locations, $this->forms->factory, $twig))->previewAction(42, 3, 'form', 'eng-GB');
    }
}
