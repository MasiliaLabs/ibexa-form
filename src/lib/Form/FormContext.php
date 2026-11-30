<?php

declare(strict_types=1);

namespace Masilia\IbexaFormBuilder\Form;

/**
 * Where a form is: the content that holds it, the field of that content, the language and the version it is shown in. A submission is
 * kept under the first two; the form is named after them, so that several forms of a page do not answer for one another.
 *
 * @internal
 */
final readonly class FormContext
{
    public function __construct(
        public int $contentId,
        public int $fieldDefinitionId,
        public string $languageCode,
        public int $versionNo,
    ) {
    }

    /** The name of the Symfony form, and the key of what it sends. */
    public function formName(): string
    {
        return sprintf('mf_%d_%d', $this->contentId, $this->fieldDefinitionId);
    }

    /** The anchor of the form in the page (what a confirmation brings the visitor back to). */
    public function anchor(): string
    {
        return sprintf('masilia-form-%d-%d', $this->contentId, $this->fieldDefinitionId);
    }

    /** What the address of the page carries once the form is sent (`?masilia_form_sent=`). */
    public function sentToken(): string
    {
        return sprintf('%d-%d', $this->contentId, $this->fieldDefinitionId);
    }
}
