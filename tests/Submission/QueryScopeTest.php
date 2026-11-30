<?php

declare(strict_types=1);

namespace Masilia\IbexaFormBuilder\Tests\Submission;

use Ibexa\Contracts\CoreSearch\Values\Query\Criterion\FieldValueCriterion;
use Ibexa\Contracts\CoreSearch\Values\Query\Criterion\LogicalAnd;
use Ibexa\Contracts\CoreSearch\Values\Query\Criterion\LogicalOr;
use Masilia\Contracts\IbexaFormBuilder\Submission\SubmissionQuery;
use Masilia\IbexaFormBuilder\Submission\QueryScope;
use PHPUnit\Framework\TestCase;

final class QueryScopeTest extends TestCase
{
    private function content(int|string|array $value, ?string $operator = null): FieldValueCriterion
    {
        return new FieldValueCriterion(SubmissionQuery::FIELD_CONTENT_ID, $value, $operator);
    }

    private function other(): FieldValueCriterion
    {
        return new FieldValueCriterion(SubmissionQuery::FIELD_LANGUAGE_CODE, 'eng-GB');
    }

    private function query(\Ibexa\Contracts\CoreSearch\Values\Query\Criterion\CriterionInterface $criterion): SubmissionQuery
    {
        return new SubmissionQuery($criterion);
    }

    public function testAFormIsPinnedDownByItsContent(): void
    {
        self::assertSame([42], QueryScope::contentIds(SubmissionQuery::forForm(42)));
        self::assertSame([42], QueryScope::contentIds(SubmissionQuery::forForm(42, languageCode: 'fre-FR', fieldDefinitionId: 7)));
    }

    public function testNothingPinnedDownMeansNoScope(): void
    {
        self::assertNull(QueryScope::contentIds(new SubmissionQuery()));
        self::assertNull(QueryScope::contentIds($this->query($this->other())));
        self::assertNull(QueryScope::contentIds($this->query($this->content(42, FieldValueCriterion::COMPARISON_NEQ))));
        self::assertNull(QueryScope::contentIds($this->query($this->content(42, FieldValueCriterion::COMPARISON_GTE))));
        self::assertNull(QueryScope::contentIds($this->query($this->content('42'))));
        self::assertNull(QueryScope::contentIds($this->query($this->content([]))));
        self::assertNull(QueryScope::contentIds($this->query($this->content([1, '2']))));
    }

    public function testAListOfContentsIsAScopeOfThoseContents(): void
    {
        self::assertSame([1, 2], QueryScope::contentIds($this->query($this->content([1, 2]))));
    }

    public function testEverySideOfAnAndHoldsSoTheNarrowestSideTells(): void
    {
        self::assertSame([1], QueryScope::contentIds($this->query(new LogicalAnd($this->content(1), $this->content([1, 2])))));
        self::assertSame([2], QueryScope::contentIds($this->query(new LogicalAnd($this->other(), $this->content([1, 2]), $this->content(2)))));
        self::assertSame([], QueryScope::contentIds($this->query(new LogicalAnd($this->content(1), $this->content(2)))), 'no content can be both: nothing is read');
        self::assertNull(QueryScope::contentIds($this->query(new LogicalAnd($this->other(), $this->other()))));
    }

    public function testAnOrIsAsWideAsItsWidestSide(): void
    {
        self::assertSame([1, 2], QueryScope::contentIds($this->query(new LogicalOr($this->content(1), $this->content(2)))));
        self::assertNull(QueryScope::contentIds($this->query(new LogicalOr($this->content(1), $this->other()))), 'a side that names no content could be any');
        self::assertNull(QueryScope::contentIds($this->query(new LogicalOr())));
    }

    public function testAQueryThatIsWidenedAfterItWasMadeIsReadAsItIsNow(): void
    {
        $query = SubmissionQuery::forForm(42);
        self::assertSame([42], QueryScope::contentIds($query));

        $query->setQuery($this->content(99));
        self::assertSame([99], QueryScope::contentIds($query));

        $query->setQuery($this->other());
        self::assertNull(QueryScope::contentIds($query));
    }
}
