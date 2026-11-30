<?php

declare(strict_types=1);

namespace Masilia\IbexaFormBuilder\Submission;

use Ibexa\Contracts\CoreSearch\Values\Query\Criterion\CriterionInterface;
use Ibexa\Contracts\CoreSearch\Values\Query\Criterion\FieldValueCriterion;
use Ibexa\Contracts\CoreSearch\Values\Query\Criterion\LogicalAnd;
use Ibexa\Contracts\CoreSearch\Values\Query\Criterion\LogicalOr;
use Masilia\Contracts\IbexaFormBuilder\Submission\SubmissionQuery;

/**
 * The contents a query reads the submissions of, found in its criteria and nowhere else. A query can be changed after it is made
 * (`setQuery()`), so what it says it is about is not to be trusted: what it asks of the table is.
 *
 * @internal
 */
final class QueryScope
{
    /**
     * @return list<int>|null The ids of the contents every row of the answer belongs to; null when the criteria do not bound them
     *                        (no criterion on the content, one that does not pin it down, an OR with a side that does not)
     */
    public static function contentIds(SubmissionQuery $query): ?array
    {
        $criterion = $query->getQuery();

        return $criterion === null ? null : self::of($criterion);
    }

    /** @return list<int>|null */
    private static function of(CriterionInterface $criterion): ?array
    {
        if ($criterion instanceof FieldValueCriterion) {
            return self::ofField($criterion);
        }

        if ($criterion instanceof LogicalAnd) {
            // every side must hold: the rows are in the contents of each side that names some, so the narrowest side tells
            $scope = null;
            foreach ($criterion->getCriteria() as $side) {
                $ids = self::of($side);
                if ($ids !== null) {
                    $scope = $scope === null ? $ids : array_values(array_intersect($scope, $ids));
                }
            }

            return $scope;
        }

        if ($criterion instanceof LogicalOr) {
            // one side may hold: every side must name its contents, or the rows could be anywhere
            $scope = [];
            foreach ($criterion->getCriteria() as $side) {
                $ids = self::of($side);
                if ($ids === null) {
                    return null;
                }
                $scope = [...$scope, ...$ids];
            }

            return $scope === [] ? null : array_values(array_unique($scope));
        }

        return null;
    }

    /** @return list<int>|null */
    private static function ofField(FieldValueCriterion $criterion): ?array
    {
        if ($criterion->getField() !== SubmissionQuery::FIELD_CONTENT_ID) {
            return null;
        }

        $value = $criterion->getValue();

        return match ($criterion->getOperator()) {
            FieldValueCriterion::COMPARISON_EQ => is_int($value) ? [$value] : null,
            FieldValueCriterion::COMPARISON_IN => is_array($value) && $value !== [] && array_filter($value, is_int(...)) === $value ? array_values($value) : null,
            default => null,
        };
    }
}
