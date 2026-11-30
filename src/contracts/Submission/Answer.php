<?php

declare(strict_types=1);

namespace Masilia\Contracts\IbexaFormBuilder\Submission;

/**
 * The answer to one question. It keeps the label and the kind the question had when it was answered, so that an export stays
 * readable when the editor changes the form afterwards.
 */
final readonly class Answer
{
    /**
     * @param string $fieldId The id of the question in the definition
     * @param mixed  $value   A scalar, a list of scalars, or (for a file) the reference of the stored file; null when left empty
     */
    public function __construct(
        public string $fieldId,
        public string $kind,
        public string $label,
        public mixed $value,
    ) {
    }
}
