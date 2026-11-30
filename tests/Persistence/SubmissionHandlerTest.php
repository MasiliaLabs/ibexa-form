<?php

declare(strict_types=1);

namespace Masilia\IbexaFormBuilder\Tests\Persistence;

use DateTimeImmutable;
use JsonException;
use Masilia\Contracts\IbexaFormBuilder\Submission\Answer;
use Masilia\Contracts\IbexaFormBuilder\Submission\SubmissionCreateStruct;
use Masilia\Contracts\IbexaFormBuilder\Submission\SubmissionQuery;
use Masilia\IbexaFormBuilder\Tests\Support\TestDatabase;
use PHPUnit\Framework\TestCase;

final class SubmissionHandlerTest extends TestCase
{
    private TestDatabase $db;

    protected function setUp(): void
    {
        $this->db = new TestDatabase();
    }

    /** @param list<Answer>|null $answers */
    private function struct(int $contentId = 42, string $language = 'eng-GB', ?int $userId = null, ?array $answers = null): SubmissionCreateStruct
    {
        return new SubmissionCreateStruct($contentId, 7, $language, 3, 'site', $userId, $answers ?? [
            new Answer('f_name', 'text', 'Name', 'Ada'),
            new Answer('f_mail', 'email', 'E-mail', 'ada@example.org'),
            new Answer('f_topics', 'checkboxes', 'Topics', ['a', 'b']),
        ]);
    }

    public function testASubmissionIsKeptWithItsAnswersInOrder(): void
    {
        $submission = $this->db->handler->create($this->struct(userId: 14));

        self::assertGreaterThan(0, $submission->id);
        self::assertSame(42, $submission->contentId);
        self::assertSame(7, $submission->fieldDefinitionId);
        self::assertSame('eng-GB', $submission->languageCode);
        self::assertSame(3, $submission->versionNo);
        self::assertSame('site', $submission->siteaccess);
        self::assertSame(14, $submission->userId);
        self::assertSame((new DateTimeImmutable('2026-06-15 10:00:00 UTC'))->getTimestamp(), $submission->created->getTimestamp());
        self::assertSame(['f_name', 'f_mail', 'f_topics'], array_map(static fn (Answer $a): string => $a->fieldId, $submission->answers));
        self::assertEquals(new Answer('f_topics', 'checkboxes', 'Topics', ['a', 'b']), $submission->answers[2]);
    }

    public function testAnAnonymousVisitorHasNoUser(): void
    {
        self::assertNull($this->db->handler->create($this->struct())->userId);
    }

    public function testTheValuesKeepTheirTypeAndTheirCharacters(): void
    {
        $answers = [
            new Answer('a', 'number', 'Count', 3),
            new Answer('b', 'number', 'Size', 1.5),
            new Answer('c', 'checkbox', 'Accept', true),
            new Answer('d', 'text', 'Empty', null),
            new Answer('e', 'text', 'Text', 'Café « été » / 日本語 "quoted"'),
            new Answer('f', 'file', 'CV', ['name' => 'cv.pdf', 'size' => 1200, 'type' => 'application/pdf', 'path' => 'a/b.pdf']),
        ];

        $loaded = $this->db->handler->load($this->db->handler->create($this->struct(answers: $answers))->id);

        self::assertNotNull($loaded);
        self::assertSame(3, $loaded->answers[0]->value);
        self::assertSame(1.5, $loaded->answers[1]->value);
        self::assertTrue($loaded->answers[2]->value);
        self::assertNull($loaded->answers[3]->value);
        self::assertSame('Café « été » / 日本語 "quoted"', $loaded->answers[4]->value);
        self::assertSame(['name' => 'cv.pdf', 'size' => 1200, 'type' => 'application/pdf', 'path' => 'a/b.pdf'], $loaded->answers[5]->value);
    }

    public function testASubmissionWithoutAnswerIsKept(): void
    {
        self::assertSame([], $this->db->handler->create($this->struct(answers: []))->answers);
    }

    public function testASubmissionThatDoesNotExistIsNothing(): void
    {
        self::assertNull($this->db->handler->load(999));
    }

    public function testASubmissionAndItsAnswersAreWrittenTogetherOrNotAtAll(): void
    {
        // a value that cannot be written as JSON stops the answers, and the submission goes with them
        $broken = $this->struct(answers: [new Answer('a', 'text', 'A', 'fine'), new Answer('b', 'text', 'B', NAN)]);

        try {
            $this->db->handler->create($broken);
            self::fail('the NAN value cannot be stored');
        } catch (JsonException) {
        }

        self::assertSame(0, $this->db->handler->count(SubmissionQuery::forForm(42)));
        self::assertSame(0, $this->db->answers->countAll());
    }

    public function testTheSubmissionsOfAFormAreFoundLatestFirstAndCounted(): void
    {
        $this->db->clock()->at('2026-06-01 10:00:00 UTC');
        $first = $this->db->handler->create($this->struct());
        $this->db->clock()->at('2026-06-02 10:00:00 UTC');
        $second = $this->db->handler->create($this->struct());
        $this->db->handler->create($this->struct(contentId: 43));

        $list = $this->db->handler->find(SubmissionQuery::forForm(42));

        self::assertSame(2, $list->totalCount);
        self::assertSame([$second->id, $first->id], array_map(static fn ($s): int => $s->id, $list->items));
        self::assertCount(3, $list->items[0]->answers);
        self::assertSame(2, $this->db->handler->count(SubmissionQuery::forForm(42)));
    }

    public function testTheSearchIsNarrowedByLanguageAndPeriod(): void
    {
        $this->db->clock()->at('2026-06-01 10:00:00 UTC');
        $this->db->handler->create($this->struct(language: 'eng-GB'));
        $this->db->clock()->at('2026-06-10 10:00:00 UTC');
        $french = $this->db->handler->create($this->struct(language: 'fre-FR'));
        $this->db->clock()->at('2026-06-20 10:00:00 UTC');
        $this->db->handler->create($this->struct(language: 'fre-FR'));

        $french = [$french->id];
        $ids = static fn ($list): array => array_map(static fn ($s): int => $s->id, $list->items);

        self::assertSame(2, $this->db->handler->find(SubmissionQuery::forForm(42, languageCode: 'fre-FR'))->totalCount);
        self::assertSame($french, $ids($this->db->handler->find(SubmissionQuery::forForm(
            42,
            languageCode: 'fre-FR',
            from: new DateTimeImmutable('2026-06-05 00:00:00 UTC'),
            to: new DateTimeImmutable('2026-06-15 00:00:00 UTC'),
        ))));
        self::assertSame(3, $this->db->handler->find(SubmissionQuery::forForm(42, fieldDefinitionId: 7))->totalCount);
        self::assertSame(0, $this->db->handler->find(SubmissionQuery::forForm(42, fieldDefinitionId: 8))->totalCount);
    }

    public function testThePagesCoverTheListWithoutOverlap(): void
    {
        for ($day = 1; $day <= 5; ++$day) {
            $this->db->clock()->at(sprintf('2026-06-%02d 10:00:00 UTC', $day));
            $this->db->handler->create($this->struct());
        }

        $page = fn (int $limit, int $offset): array => array_map(
            static fn ($s): int => $s->id,
            $this->db->handler->find(SubmissionQuery::forForm(42, limit: $limit, offset: $offset))->items,
        );

        $one = $page(2, 0);
        $two = $page(2, 2);
        $three = $page(2, 4);

        self::assertCount(2, $one);
        self::assertCount(2, $two);
        self::assertCount(1, $three);
        self::assertCount(5, array_unique([...$one, ...$two, ...$three]));
        self::assertSame(5, $this->db->handler->find(SubmissionQuery::forForm(42, limit: 2))->totalCount, 'the total is the whole list, not the page');
    }

    public function testDeletingASubmissionDeletesItsAnswers(): void
    {
        $kept = $this->db->handler->create($this->struct());
        $gone = $this->db->handler->create($this->struct());

        $this->db->handler->delete($gone->id);

        self::assertNull($this->db->handler->load($gone->id));
        self::assertNotNull($this->db->handler->load($kept->id));
        self::assertSame(3, $this->db->answers->countAll(), 'only the answers of the submission that is kept are left');
    }

    public function testDeletingAContentDeletesItsSubmissionsOnly(): void
    {
        $this->db->handler->create($this->struct());
        $this->db->handler->create($this->struct());
        $other = $this->db->handler->create($this->struct(contentId: 43));

        self::assertSame(2, $this->db->handler->deleteByContent(42));

        self::assertSame(0, $this->db->handler->count(SubmissionQuery::forForm(42)));
        self::assertSame([$other->id], array_map(static fn ($s): int => $s->id, $this->db->handler->find(SubmissionQuery::forForm(43))->items));
        self::assertSame(3, $this->db->answers->countAll());
        self::assertSame(0, $this->db->handler->deleteByContent(999));
    }
}
