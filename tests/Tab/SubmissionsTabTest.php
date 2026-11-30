<?php

declare(strict_types=1);

namespace Masilia\IbexaFormBuilder\Tests\Tab;

use Ibexa\Contracts\Core\Repository\PermissionResolver;
use Ibexa\Contracts\Core\Repository\Values\Content\Content;
use Ibexa\Contracts\Core\Repository\Values\ContentType\ContentType;
use Ibexa\Core\Base\Exceptions\UnauthorizedException as RepositoryUnauthorized;
use Ibexa\Core\Repository\Values\ContentType\FieldDefinition;
use Ibexa\Core\Repository\Values\ContentType\FieldDefinitionCollection;
use Masilia\Contracts\IbexaFormBuilder\Submission\SubmissionList;
use Masilia\Contracts\IbexaFormBuilder\Submission\SubmissionQuery;
use Masilia\Contracts\IbexaFormBuilder\Submission\SubmissionService;
use Masilia\IbexaFormBuilder\Tab\SubmissionsTab;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;
use Twig\Loader\ArrayLoader;

final class SubmissionsTabTest extends TestCase
{
    private PermissionResolver&MockObject $permissions;
    private SubmissionService&MockObject $submissions;

    protected function setUp(): void
    {
        $this->permissions = $this->createMock(PermissionResolver::class);
        $this->submissions = $this->createMock(SubmissionService::class);
    }

    private function tab(): SubmissionsTab
    {
        $translator = $this->createMock(TranslatorInterface::class);
        $translator->method('trans')->willReturnCallback(static fn (string $id): string => $id);
        $urls = $this->createMock(UrlGeneratorInterface::class);
        $urls->method('generate')->willReturnCallback(static fn (string $name, array $parameters): string => $name.'?'.http_build_query($parameters));

        return new SubmissionsTab(new Environment(new ArrayLoader()), $translator, new EventDispatcher(), $this->submissions, $this->permissions, $urls);
    }

    /** @param list<string> $types The field types of the content type */
    private function contentType(array $types): ContentType
    {
        $type = $this->createMock(ContentType::class);
        $type->method('getFieldDefinitions')->willReturn(new FieldDefinitionCollection(array_map(
            static fn (string $fieldType, int $index): FieldDefinition => new FieldDefinition(['id' => 10 + $index, 'identifier' => 'field_'.$index, 'fieldTypeIdentifier' => $fieldType]),
            $types,
            array_keys($types),
        )));

        return $type;
    }

    public function testItIsPartOfTheViewOfAContentAndComesAfterTheOtherTabs(): void
    {
        $tab = $this->tab();

        self::assertSame('masilia-form-submissions', $tab->getIdentifier());
        self::assertSame('tab.name', $tab->getName());
        self::assertSame(850, $tab->getOrder());
        self::assertSame('ibexa-tab-location-view-masilia-form-submissions', SubmissionsTab::URI_FRAGMENT);
    }

    public function testItIsThereOnlyForAContentThatHoldsAFormAndForWhoMayReadSubmissions(): void
    {
        $this->permissions->method('hasAccess')->willReturnOnConsecutiveCalls(true, [['limitation' => 'Subtree']], false);

        self::assertTrue($this->tab()->evaluate(['contentType' => $this->contentType(['ibexa_string', 'masilia_form'])]));
        self::assertTrue($this->tab()->evaluate(['contentType' => $this->contentType(['masilia_form'])]), 'a limited policy still shows the tab: the service says which forms');
        self::assertFalse($this->tab()->evaluate(['contentType' => $this->contentType(['masilia_form'])]), 'no policy at all');
    }

    public function testItIsNotThereForAContentWithoutAForm(): void
    {
        $this->permissions->method('hasAccess')->willReturn(true);

        self::assertFalse($this->tab()->evaluate(['contentType' => $this->contentType(['ibexa_string'])]));
        self::assertFalse($this->tab()->evaluate([]));
    }

    public function testItGivesTheLatestSubmissionsTheirCountAndTheWayToTheRest(): void
    {
        $content = $this->createMock(Content::class);
        $content->method('getId')->willReturn(42);
        $this->submissions->expects(self::once())->method('findSubmissions')
            ->with(self::callback(static fn (SubmissionQuery $query): bool => $query->getLimit() === SubmissionsTab::LATEST))
            ->willReturn(new SubmissionList([], 25));

        $parameters = $this->tab()->getTemplateParameters(['content' => $content, 'contentType' => $this->contentType(['ibexa_string', 'masilia_form']), 'location' => 'kept']);

        self::assertSame(25, $parameters['total']);
        self::assertFalse($parameters['forbidden']);
        self::assertSame('kept', $parameters['location'], 'what the view gave is still there');
        self::assertSame('masilia.form_builder.submission.list?contentId=42&field=11', $parameters['list_url']);
        self::assertSame('masilia.form_builder.submission.export?contentId=42&field=11', $parameters['export_url']);
    }

    public function testAUserWhoMayNotReadThisFormIsToldSoInsteadOfBreakingThePage(): void
    {
        $content = $this->createMock(Content::class);
        $content->method('getId')->willReturn(42);
        $this->submissions->method('findSubmissions')->willThrowException(new RepositoryUnauthorized('masilia_form', 'read_submissions'));

        $parameters = $this->tab()->getTemplateParameters(['content' => $content, 'contentType' => $this->contentType(['masilia_form'])]);

        self::assertTrue($parameters['forbidden']);
        self::assertSame([], $parameters['submissions']);
        self::assertSame(0, $parameters['total']);
    }
}
