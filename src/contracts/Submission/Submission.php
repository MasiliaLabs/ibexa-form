<?php

declare(strict_types=1);

namespace Masilia\Contracts\IbexaFormBuilder\Submission;

use DateTimeImmutable;

/** A form that a visitor sent. */
final readonly class Submission
{
    /**
     * @param int|null     $userId  The Ibexa user who sent it; null for an anonymous visitor
     * @param list<Answer> $answers In the order of the questions
     */
    public function __construct(
        public int $id,
        public int $contentId,
        public int $fieldDefinitionId,
        public string $languageCode,
        public int $versionNo,
        public string $siteaccess,
        public ?int $userId,
        public DateTimeImmutable $created,
        public array $answers = [],
    ) {
    }
}
