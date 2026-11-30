<?php

declare(strict_types=1);

namespace Masilia\IbexaFormBuilder\Form\ActionDispatcher;

use Ibexa\ContentForms\Form\ActionDispatcher\AbstractActionDispatcher;
use Masilia\IbexaFormBuilder\Form\SubmissionData;
use Symfony\Component\Form\FormInterface;

/**
 * Hands a valid submission to the processors, as the content forms of Ibexa do for a content that is published or a user that
 * registers: the event `masilia_form.submit` first, then `masilia_form.submit.submit`. The processors subscribe to the first.
 *
 * @internal
 */
final class SubmissionDispatcher extends AbstractActionDispatcher
{
    public const string EVENT = 'masilia_form.submit';
    public const string ACTION = 'submit';

    /** @param FormInterface<mixed> $form */
    public function submit(FormInterface $form, SubmissionData $data): void
    {
        $this->dispatchFormAction($form, $data, self::ACTION);
    }

    protected function getActionEventBaseName(): string
    {
        return self::EVENT;
    }
}
