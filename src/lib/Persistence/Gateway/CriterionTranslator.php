<?php

declare(strict_types=1);

namespace Masilia\IbexaForm\Persistence\Gateway;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\ParameterType;
use Doctrine\DBAL\Query\Expression\CompositeExpression;
use Doctrine\DBAL\Query\QueryBuilder;
use Ibexa\Contracts\CoreSearch\Values\Query\Criterion\AbstractCompositeCriterion;
use Ibexa\Contracts\CoreSearch\Values\Query\Criterion\CriterionInterface;
use Ibexa\Contracts\CoreSearch\Values\Query\Criterion\FieldValueCriterion;
use Ibexa\Contracts\CoreSearch\Values\Query\Criterion\LogicalAnd;
use Ibexa\Contracts\CoreSearch\Values\Query\Criterion\LogicalOr;
use Ibexa\Contracts\CoreSearch\Values\Query\SortClause\FieldValueSortClause;
use Ibexa\Contracts\CoreSearch\Values\Query\SortDirection;
use InvalidArgumentException;

/**
 * The criteria and the sort clauses of ibexa/core-search (its contracts: `FieldValueCriterion`, `LogicalAnd`, `LogicalOr`,
 * `FieldValueSortClause`) as the conditions and the order of a DBAL query on one table. Only the columns that the table has may be
 * named: what comes from a query is never put in the SQL as it is.
 *
 * @internal
 */
final readonly class CriterionTranslator
{
    /** The escape character of LIKE, as the SQL writes it. */
    private const string ESCAPE = "'!'";

    /** @param array<string, ParameterType::*> $columns The columns of the table, with their type */
    public function __construct(private array $columns)
    {
    }

    public function where(QueryBuilder $query, ?CriterionInterface $criterion): void
    {
        if ($criterion !== null) {
            $query->andWhere($this->expression($query, $criterion));
        }
    }

    /** @param iterable<FieldValueSortClause|object> $clauses */
    public function order(QueryBuilder $query, iterable $clauses): void
    {
        foreach ($clauses as $clause) {
            if (!$clause instanceof FieldValueSortClause) {
                throw new InvalidArgumentException(sprintf('The sort clause %s is not supported.', $clause::class));
            }
            $query->addOrderBy($this->column($clause->getField()), $clause->getDirection() === SortDirection::DESC ? 'DESC' : 'ASC');
        }
    }

    private function expression(QueryBuilder $query, CriterionInterface $criterion): string|CompositeExpression
    {
        if ($criterion instanceof AbstractCompositeCriterion) {
            $parts = array_map(fn (CriterionInterface $part): string|CompositeExpression => $this->expression($query, $part), $criterion->getCriteria());
            if ($parts === []) {
                return '1 = 1';
            }

            return match (true) {
                $criterion instanceof LogicalAnd => CompositeExpression::and(...$parts),
                $criterion instanceof LogicalOr => CompositeExpression::or(...$parts),
                default => throw new InvalidArgumentException(sprintf('The criterion %s is not supported.', $criterion::class)),
            };
        }
        if (!$criterion instanceof FieldValueCriterion) {
            throw new InvalidArgumentException(sprintf('The criterion %s is not supported.', $criterion::class));
        }

        $column = $this->column($criterion->getField());
        $value = $criterion->getValue();
        $operator = $criterion->getOperator();
        $type = $this->columns[$criterion->getField()];

        if (in_array($operator, [FieldValueCriterion::COMPARISON_IN, FieldValueCriterion::COMPARISON_NIN], true)) {
            $values = is_array($value) ? array_values($value) : [$value];
            if ($values === []) {
                // nothing is in an empty list, and everything is outside of it
                return $operator === FieldValueCriterion::COMPARISON_IN ? '1 = 0' : '1 = 1';
            }
            $parameter = $query->createNamedParameter($values, $type === ParameterType::INTEGER ? ArrayParameterType::INTEGER : ArrayParameterType::STRING);

            return $operator === FieldValueCriterion::COMPARISON_IN ? $query->expr()->in($column, $parameter) : $query->expr()->notIn($column, $parameter);
        }
        if ($value === null) {
            return match ($operator) {
                FieldValueCriterion::COMPARISON_EQ => $query->expr()->isNull($column),
                FieldValueCriterion::COMPARISON_NEQ => $query->expr()->isNotNull($column),
                default => throw new InvalidArgumentException(sprintf('The comparison "%s" with null is not supported.', $operator)),
            };
        }

        return match ($operator) {
            FieldValueCriterion::COMPARISON_EQ => $query->expr()->eq($column, $query->createNamedParameter($value, $type)),
            FieldValueCriterion::COMPARISON_NEQ => $query->expr()->neq($column, $query->createNamedParameter($value, $type)),
            FieldValueCriterion::COMPARISON_LT => $query->expr()->lt($column, $query->createNamedParameter($value, $type)),
            FieldValueCriterion::COMPARISON_LTE => $query->expr()->lte($column, $query->createNamedParameter($value, $type)),
            FieldValueCriterion::COMPARISON_GT => $query->expr()->gt($column, $query->createNamedParameter($value, $type)),
            FieldValueCriterion::COMPARISON_GTE => $query->expr()->gte($column, $query->createNamedParameter($value, $type)),
            FieldValueCriterion::COMPARISON_CONTAINS => $query->expr()->like($column, $query->createNamedParameter('%'.self::escapeLike((string) $value).'%'), self::ESCAPE),
            FieldValueCriterion::COMPARISON_STARTS_WITH => $query->expr()->like($column, $query->createNamedParameter(self::escapeLike((string) $value).'%'), self::ESCAPE),
            FieldValueCriterion::COMPARISON_ENDS_WITH => $query->expr()->like($column, $query->createNamedParameter('%'.self::escapeLike((string) $value)), self::ESCAPE),
            default => throw new InvalidArgumentException(sprintf('The comparison "%s" is not supported.', $operator)),
        };
    }

    /** A column that the table has, and nothing else, goes in the SQL. */
    private function column(string $field): string
    {
        if (!array_key_exists($field, $this->columns)) {
            throw new InvalidArgumentException(sprintf('The column "%s" is not one of the table (%s).', $field, implode(', ', array_keys($this->columns))));
        }

        return $field;
    }

    /** `%` and `_` of a value are letters, not jokers: escaped with a character that every platform takes (a backslash depends on the SQL mode). */
    private static function escapeLike(string $value): string
    {
        return str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $value);
    }
}
