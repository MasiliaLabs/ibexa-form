<?php

declare(strict_types=1);

namespace Masilia\Contracts\IbexaFormBuilder\Submission;

use DateTimeImmutable;
use Ibexa\Contracts\CoreSearch\Values\Query\AbstractCriterionQuery;
use Ibexa\Contracts\CoreSearch\Values\Query\Criterion\CriterionInterface;
use Ibexa\Contracts\CoreSearch\Values\Query\Criterion\FieldValueCriterion;
use Ibexa\Contracts\CoreSearch\Values\Query\Criterion\LogicalAnd;
use Ibexa\Contracts\CoreSearch\Values\Query\SortClause\FieldValueSortClause;

/**
 * A search among the submissions, written with the criteria of Ibexa (`ibexa/core-search`) on the fields below.
 *
 * @extends AbstractCriterionQuery<FieldValueSortClause, CriterionInterface>
 */
final class SubmissionQuery extends AbstractCriterionQuery
{
    public const string FIELD_ID = 'id';
    public const string FIELD_CONTENT_ID = 'content_id';
    public const string FIELD_FIELD_DEFINITION_ID = 'field_definition_id';
    public const string FIELD_LANGUAGE_CODE = 'language_code';
    public const string FIELD_SITEACCESS = 'siteaccess';
    public const string FIELD_USER_ID = 'user_id';
    public const string FIELD_CREATED = 'created';

    /** The submissions of one form, the latest first, optionally of one language and of a period (both bounds included). */
    public static function forForm(
        int $contentId,
        ?int $fieldDefinitionId = null,
        ?string $languageCode = null,
        ?DateTimeImmutable $from = null,
        ?DateTimeImmutable $to = null,
        ?int $limit = self::DEFAULT_LIMIT,
        int $offset = 0,
    ): self {
        $criteria = [new FieldValueCriterion(self::FIELD_CONTENT_ID, $contentId)];
        if ($fieldDefinitionId !== null) {
            $criteria[] = new FieldValueCriterion(self::FIELD_FIELD_DEFINITION_ID, $fieldDefinitionId);
        }
        if ($languageCode !== null) {
            $criteria[] = new FieldValueCriterion(self::FIELD_LANGUAGE_CODE, $languageCode);
        }
        if ($from !== null) {
            $criteria[] = new FieldValueCriterion(self::FIELD_CREATED, $from->getTimestamp(), FieldValueCriterion::COMPARISON_GTE);
        }
        if ($to !== null) {
            $criteria[] = new FieldValueCriterion(self::FIELD_CREATED, $to->getTimestamp(), FieldValueCriterion::COMPARISON_LTE);
        }

        return new self(
            new LogicalAnd(...$criteria),
            [new FieldValueSortClause(self::FIELD_CREATED, FieldValueSortClause::SORT_DESC), new FieldValueSortClause(self::FIELD_ID, FieldValueSortClause::SORT_DESC)],
            $limit,
            $offset,
        );
    }
}
