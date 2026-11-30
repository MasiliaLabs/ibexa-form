<?php

declare(strict_types=1);

namespace Masilia\IbexaFormBuilder\Tests\Capability;

use Ibexa\Contracts\Core\Repository\ContentService;
use Ibexa\Contracts\Core\Repository\PermissionResolver;
use Masilia\Contracts\IbexaAi\Os\Risk;
use Masilia\Contracts\IbexaFormBuilder\Submission\Answer;
use Masilia\Contracts\IbexaFormBuilder\Submission\SubmissionCreateStruct;
use Masilia\Contracts\IbexaFormBuilder\Submission\SubmissionService;
use Masilia\IbexaFormBuilder\Capability\FormKindsListCapability;
use Masilia\IbexaFormBuilder\Capability\SubmissionsCountCapability;
use Masilia\IbexaFormBuilder\Capability\SubmissionsListCapability;
use Masilia\IbexaFormBuilder\FieldType\Form\Serializer\FormDefinitionNormalizer;
use Masilia\IbexaFormBuilder\FieldType\Form\Value;
use Masilia\IbexaFormBuilder\Skill\FormBuilderSkill;
use Masilia\IbexaFormBuilder\Submission\PermissionAwareSubmissionService;
use Masilia\IbexaFormBuilder\Tests\Support\TestDatabase;
use Masilia\IbexaFormBuilder\Tests\Support\TestForms;
use PHPUnit\Framework\TestCase;
use Symfony\Component\EventDispatcher\EventDispatcher;

final class CapabilitiesTest extends TestCase
{
    private function service(TestDatabase $db, bool $allowed = true): SubmissionService
    {
        $permissions = $this->createMock(PermissionResolver::class);
        $permissions->method('hasAccess')->willReturn($allowed);
        $permissions->method('canUser')->willReturn($allowed);
        $contents = $this->createMock(ContentService::class);
        $contents->method('loadContentInfo')->willThrowException(new \Ibexa\Core\Base\Exceptions\NotFoundException('content', 42));

        return new PermissionAwareSubmissionService($db->handler, $permissions, $contents, new EventDispatcher());
    }

    private function filled(): TestDatabase
    {
        $db = new TestDatabase();
        foreach (['eng-GB' => 'Ada', 'fre-FR' => 'Grace'] as $language => $name) {
            $db->handler->create(new SubmissionCreateStruct(42, 7, $language, 1, 'site', null, [
                new Answer('f_name', 'text', 'Name', $name),
                new Answer('f_cv', 'file', 'CV', ['name' => 'cv.pdf', 'size' => 10, 'type' => 'application/pdf', 'path' => '42/secret/path.pdf']),
            ]));
        }

        return $db;
    }

    public function testTheKindsAreGivenWithTheShapeOfTheValue(): void
    {
        $result = (new FormKindsListCapability((new TestForms())->kinds()))->execute([])->toArray();

        self::assertTrue($result['success']);
        $kinds = $result['data']['kinds'];
        self::assertCount(14, $kinds);
        self::assertSame('text', $kinds[0]['id']);
        self::assertTrue($kinds[7]['has_choices'], 'select');
        self::assertFalse(array_values(array_filter($kinds, static fn (array $kind): bool => $kind['id'] === 'paragraph'))[0]['answered_by_the_visitor']);
    }

    public function testTheValueThatIsShownIsAValueTheFieldTypeReadsBack(): void
    {
        $shape = FormKindsListCapability::shape();

        $value = (new FormDefinitionNormalizer())->denormalize($shape, Value::class);

        self::assertInstanceOf(Value::class, $value);
        self::assertSame(['q_name', 'q_mail', 'q_topic'], array_map(static fn ($field): string => $field->id, $value->definition->fields));
        self::assertSame('q_mail', $value->definition->notifications->replyToField);
        self::assertSame($shape, (new FormDefinitionNormalizer())->normalize($value), 'what is shown is what is stored: nothing in it is lost or changed');
    }

    public function testEachCapabilityIsNamedAndSaysWhatItNeeds(): void
    {
        $kinds = new FormKindsListCapability((new TestForms())->kinds());
        $count = new SubmissionsCountCapability($this->service(new TestDatabase()));
        $list = new SubmissionsListCapability($this->service(new TestDatabase()));

        self::assertSame(['form.kinds.list', 'form.submissions.count', 'form.submissions.list'], [$kinds->name(), $count->name(), $list->name()]);
        self::assertSame([Risk::READ, Risk::READ, Risk::ACCESS], [$kinds->risk(), $count->risk(), $list->risk()], 'what visitors typed is behind an approval');
        self::assertSame([], $kinds->requires());
        self::assertSame([['masilia_form', 'read_submissions']], $count->requires());
        self::assertSame([['masilia_form', 'read_submissions']], $list->requires());
        foreach ([$kinds, $count, $list] as $capability) {
            self::assertSame('object', $capability->inputSchema()['type']);
            self::assertNotSame('', $capability->summary());
            self::assertNotSame([], $capability->examples());
            self::assertNull($capability->validate([]));
        }
    }

    public function testTheSubmissionsAreCounted(): void
    {
        $capability = new SubmissionsCountCapability($this->service($this->filled()));

        self::assertSame(2, $capability->execute(['content' => 42])->toArray()['data']['count']);
        self::assertSame(1, $capability->execute(['content' => 42, 'language' => 'fre-FR'])->toArray()['data']['count']);
        self::assertSame(0, $capability->execute(['content' => 43])->toArray()['data']['count']);
    }

    public function testTheSubmissionsAreListedLatestFirstWithWhatWasTyped(): void
    {
        $capability = new SubmissionsListCapability($this->service($this->filled()));

        $data = $capability->execute(['content' => 42, 'limit' => 1])->toArray()['data'];

        self::assertSame(2, $data['total']);
        self::assertCount(1, $data['submissions']);
        self::assertSame('Grace', $data['submissions'][0]['answers'][0]['answer']);
        self::assertSame('Name', $data['submissions'][0]['answers'][0]['question']);
    }

    public function testAFileIsNamedAndItsPathIsNeverGiven(): void
    {
        $capability = new SubmissionsListCapability($this->service($this->filled()));

        $json = json_encode($capability->execute(['content' => 42])->toArray(), JSON_THROW_ON_ERROR);

        self::assertStringContainsString('cv.pdf', $json);
        self::assertStringNotContainsString('secret', $json);
        self::assertStringNotContainsString('path.pdf', $json);
    }

    public function testTheLimitIsKeptInItsBounds(): void
    {
        $capability = new SubmissionsListCapability($this->service($this->filled()));

        self::assertCount(1, $capability->execute(['content' => 42, 'limit' => 0])->toArray()['data']['submissions'], 'at least one');
        self::assertCount(2, $capability->execute(['content' => 42, 'limit' => 5000])->toArray()['data']['submissions']);
    }

    public function testAUserWhoMayNotReadTheSubmissionsIsToldSoAndGetsNone(): void
    {
        $db = $this->filled();
        $denied = $this->createMock(PermissionResolver::class);
        $denied->method('hasAccess')->willReturn(false);
        $denied->method('canUser')->willReturn(false);
        $contents = $this->createMock(ContentService::class);
        $contents->method('loadContentInfo')->willReturn(new \Ibexa\Contracts\Core\Repository\Values\Content\ContentInfo(['id' => 42]));
        $service = new PermissionAwareSubmissionService($db->handler, $denied, $contents, new EventDispatcher());

        foreach ([new SubmissionsListCapability($service), new SubmissionsCountCapability($service)] as $capability) {
            $result = $capability->execute(['content' => 42])->toArray();

            self::assertFalse($result['success'], $capability->name());
            self::assertStringContainsString('may not read', json_encode($result, JSON_THROW_ON_ERROR));
            self::assertStringNotContainsString('Ada', json_encode($result, JSON_THROW_ON_ERROR));
        }
    }

    public function testThePreviewOfAListSaysThatItShowsPersonalData(): void
    {
        $preview = (new SubmissionsListCapability($this->service(new TestDatabase())))->preview(['content' => 42, 'limit' => 5]);

        self::assertStringContainsString('personal data', json_encode($preview, JSON_THROW_ON_ERROR) ?: '');
    }

    public function testTheSkillTellsHowAFormIsMade(): void
    {
        $skill = new FormBuilderSkill();

        self::assertSame('The forms', $skill->name());
        foreach (['form.kinds.list', 'form.submissions.count', 'form.submissions.list', 'content.create', 'masilia_form', 'replyToField'] as $word) {
            self::assertStringContainsString($word, $skill->instructions());
        }
    }
}
