<?php

declare(strict_types=1);

namespace Masilia\IbexaFormBuilder\Tests\Contracts;

use DateTimeImmutable;
use Ibexa\Contracts\CoreSearch\Values\Query\Criterion\FieldValueCriterion;
use Ibexa\Contracts\CoreSearch\Values\Query\Criterion\LogicalAnd;
use Ibexa\Contracts\CoreSearch\Values\Query\SortDirection;
use Masilia\Contracts\IbexaFormBuilder\Submission\SubmissionQuery;
use PHPUnit\Framework\TestCase;

final class SubmissionQueryTest extends TestCase
{
    /** @return list<array{string, mixed, string}> field, value, operator */
    private function criteria(SubmissionQuery $query): array
    {
        $and = $query->getQuery();
        self::assertInstanceOf(LogicalAnd::class, $and);

        $criteria = [];
        foreach ($and->getCriteria() as $criterion) {
            self::assertInstanceOf(FieldValueCriterion::class, $criterion);
            $criteria[] = [$criterion->getField(), $criterion->getValue(), $criterion->getOperator()];
        }

        return $criteria;
    }

    public function testAFormIsFoundByItsContent(): void
    {
        $query = SubmissionQuery::forForm(42);

        self::assertSame([[SubmissionQuery::FIELD_CONTENT_ID, 42, '=']], $this->criteria($query));
        self::assertSame(SubmissionQuery::DEFAULT_LIMIT, $query->getLimit());
        self::assertSame(0, $query->getOffset());
    }

    public function testTheOptionsNarrowTheSearch(): void
    {
        $query = SubmissionQuery::forForm(
            42,
            7,
            'fre-FR',
            new DateTimeImmutable('2026-01-01T00:00:00+00:00'),
            new DateTimeImmutable('2026-01-31T23:59:59+00:00'),
            10,
            20,
        );

        self::assertSame(
            [
                [SubmissionQuery::FIELD_CONTENT_ID, 42, '='],
                [SubmissionQuery::FIELD_FIELD_DEFINITION_ID, 7, '='],
                [SubmissionQuery::FIELD_LANGUAGE_CODE, 'fre-FR', '='],
                [SubmissionQuery::FIELD_CREATED, 1767225600, '>='],
                [SubmissionQuery::FIELD_CREATED, 1769903999, '<='],
            ],
            $this->criteria($query),
        );
        self::assertSame(10, $query->getLimit());
        self::assertSame(20, $query->getOffset());
    }

    public function testTheLatestSubmissionComesFirst(): void
    {
        $sort = SubmissionQuery::forForm(42)->getSortClauses();

        self::assertCount(2, $sort);
        self::assertSame(SortDirection::DESC, $sort[0]->getDirection());
        self::assertSame(SubmissionQuery::FIELD_CREATED, $sort[0]->getField());
    }
}
