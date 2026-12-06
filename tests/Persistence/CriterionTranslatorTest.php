<?php

declare(strict_types=1);

namespace Masilia\IbexaForm\Tests\Persistence;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\ParameterType;
use Ibexa\Contracts\CoreSearch\Values\Query\Criterion\FieldValueCriterion;
use Ibexa\Contracts\CoreSearch\Values\Query\Criterion\LogicalAnd;
use Ibexa\Contracts\CoreSearch\Values\Query\Criterion\LogicalOr;
use Ibexa\Contracts\CoreSearch\Values\Query\SortClause\FieldValueSortClause;
use InvalidArgumentException;
use Masilia\IbexaForm\Persistence\Gateway\CriterionTranslator;
use PHPUnit\Framework\TestCase;

/** The criteria of ibexa/core-search as the conditions of a query, run on a real (SQLite) table: what is found is what is checked, not the SQL. */
final class CriterionTranslatorTest extends TestCase
{
    private Connection $db;
    private CriterionTranslator $translator;

    protected function setUp(): void
    {
        $this->db = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $this->db->executeStatement('CREATE TABLE t (id INTEGER PRIMARY KEY, name TEXT NOT NULL, n INTEGER NULL)');
        foreach ([[1, 'alpha', 10], [2, 'beta', 20], [3, '50% off', null], [4, 'a_b', 30], [5, 'a!c', 40], [6, 'axb', 50]] as [$id, $name, $n]) {
            $this->db->insert('t', ['id' => $id, 'name' => $name, 'n' => $n]);
        }
        $this->translator = new CriterionTranslator(['id' => ParameterType::INTEGER, 'name' => ParameterType::STRING, 'n' => ParameterType::INTEGER]);
    }

    /**
     * @param list<FieldValueSortClause> $order
     *
     * @return list<int> the ids found
     */
    private function ids(?object $criterion, array $order = []): array
    {
        $query = $this->db->createQueryBuilder()->select('id')->from('t');
        $this->translator->where($query, $criterion);
        $this->translator->order($query, $order ?: [new FieldValueSortClause('id')]);

        return array_map(intval(...), $query->executeQuery()->fetchFirstColumn());
    }

    public function testNothingAskedIsEverything(): void
    {
        self::assertSame([1, 2, 3, 4, 5, 6], $this->ids(null));
    }

    public function testTheComparisons(): void
    {
        self::assertSame([2], $this->ids(new FieldValueCriterion('id', 2)));
        self::assertSame([1, 3, 4, 5, 6], $this->ids(new FieldValueCriterion('id', 2, FieldValueCriterion::COMPARISON_NEQ)));
        self::assertSame([1], $this->ids(new FieldValueCriterion('n', 20, FieldValueCriterion::COMPARISON_LT)));
        self::assertSame([1, 2], $this->ids(new FieldValueCriterion('n', 20, FieldValueCriterion::COMPARISON_LTE)));
        self::assertSame([4, 5, 6], $this->ids(new FieldValueCriterion('n', 20, FieldValueCriterion::COMPARISON_GT)));
        self::assertSame([2, 4, 5, 6], $this->ids(new FieldValueCriterion('n', 20, FieldValueCriterion::COMPARISON_GTE)));
        self::assertSame([1], $this->ids(new FieldValueCriterion('name', 'alpha')));
    }

    public function testAListIsInAndAnEmptyListIsNothing(): void
    {
        self::assertSame([1, 4], $this->ids(new FieldValueCriterion('id', [1, 4])));
        self::assertSame([2, 3, 5, 6], $this->ids(new FieldValueCriterion('id', [1, 4], FieldValueCriterion::COMPARISON_NIN)));
        self::assertSame([], $this->ids(new FieldValueCriterion('id', [])), 'nothing is in an empty list');
        self::assertSame([1, 2, 3, 4, 5, 6], $this->ids(new FieldValueCriterion('id', [], FieldValueCriterion::COMPARISON_NIN)), 'everything is outside of it');
        self::assertSame(['alpha'], $this->names(new FieldValueCriterion('name', ['alpha', 'gamma'])), 'a list of strings');
    }

    public function testNullIsTestedAsNull(): void
    {
        self::assertSame([3], $this->ids(new FieldValueCriterion('n', null)));
        self::assertSame([1, 2, 4, 5, 6], $this->ids(new FieldValueCriterion('n', null, FieldValueCriterion::COMPARISON_NEQ)));
    }

    public function testThePercentAndTheUnderscoreOfAValueAreLetters(): void
    {
        self::assertSame([3], $this->ids(new FieldValueCriterion('name', '50%', FieldValueCriterion::COMPARISON_STARTS_WITH)), '% is not a joker');
        self::assertSame([4], $this->ids(new FieldValueCriterion('name', 'a_b', FieldValueCriterion::COMPARISON_CONTAINS)), '_ is not a joker: "axb" is not a_b');
        self::assertSame([5], $this->ids(new FieldValueCriterion('name', 'a!c', FieldValueCriterion::COMPARISON_CONTAINS)), 'the escape character itself is a letter');
        self::assertSame([1, 2], $this->ids(new FieldValueCriterion('name', 'a', FieldValueCriterion::COMPARISON_ENDS_WITH)));
    }

    public function testLogicalCriteriaAndTheEmptyOnes(): void
    {
        $and = new LogicalAnd(new FieldValueCriterion('n', 20, FieldValueCriterion::COMPARISON_GTE), new FieldValueCriterion('n', 40, FieldValueCriterion::COMPARISON_LTE));
        $or = new LogicalOr(new FieldValueCriterion('id', 1), new FieldValueCriterion('id', 6));
        $nested = new LogicalAnd($or, new FieldValueCriterion('n', 20, FieldValueCriterion::COMPARISON_GT));

        self::assertSame([2, 4, 5], $this->ids($and));
        self::assertSame([1, 6], $this->ids($or));
        self::assertSame([6], $this->ids($nested));
        self::assertSame([1, 2, 3, 4, 5, 6], $this->ids(new LogicalAnd()), 'no condition is every row');
    }

    public function testTheOrderGoesBothWaysAndOnSeveralColumns(): void
    {
        self::assertSame([6, 5, 4, 3, 2, 1], $this->ids(null, [new FieldValueSortClause('id', FieldValueSortClause::SORT_DESC)]));
        self::assertSame([3, 1, 2, 4, 5, 6], $this->ids(null, [new FieldValueSortClause('n'), new FieldValueSortClause('id')]), 'null sorts first');
    }

    public function testOnlyTheColumnsOfTheTableAreNamed(): void
    {
        foreach (['nope', 'id; DROP TABLE t', 'id OR 1=1', ''] as $column) {
            try {
                $this->ids(new FieldValueCriterion($column, 1));
                self::fail('The column "'.$column.'" is not one of the table.');
            } catch (InvalidArgumentException $e) {
                self::assertStringContainsString('is not one of the table', $e->getMessage());
            }
        }
        $this->expectException(InvalidArgumentException::class);
        $this->ids(null, [new FieldValueSortClause('name; DROP TABLE t')]);
    }

    public function testWhatIsNotSupportedIsSaidAndNotIgnored(): void
    {
        foreach ([FieldValueCriterion::COMPARISON_MEMBER_OF, 'SOUNDS_LIKE'] as $operator) {
            try {
                $this->ids(new FieldValueCriterion('name', 'x', $operator));
                self::fail('The comparison "'.$operator.'" is not supported.');
            } catch (InvalidArgumentException $e) {
                self::assertStringContainsString('not supported', $e->getMessage());
            }
        }
        $this->expectException(InvalidArgumentException::class);
        $this->ids(new FieldValueCriterion('n', null, FieldValueCriterion::COMPARISON_GT));
    }

    public function testTheTableSurvivesAnAttackInAValue(): void
    {
        self::assertSame([], $this->ids(new FieldValueCriterion('name', "x'; DROP TABLE t; --")));
        self::assertSame([1, 2, 3, 4, 5, 6], $this->ids(null), 'the rows are all there');
    }

    /** @return list<string> */
    private function names(?object $criterion): array
    {
        $query = $this->db->createQueryBuilder()->select('name')->from('t');
        $this->translator->where($query, $criterion);

        return array_map(strval(...), $query->executeQuery()->fetchFirstColumn());
    }
}
