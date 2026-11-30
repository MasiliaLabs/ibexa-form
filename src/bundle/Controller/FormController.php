<?php

declare(strict_types=1);

namespace Masilia\Bundle\IbexaFormBuilder\Controller;

use Ibexa\Contracts\Core\Repository\ContentService;
use Ibexa\Contracts\Core\Repository\Exceptions\NotFoundException;
use Ibexa\Contracts\Core\Repository\Exceptions\UnauthorizedException;
use Masilia\Contracts\IbexaFormBuilder\Definition\FormDefinition;
use Masilia\IbexaFormBuilder\FieldType\Form\Type;
use Masilia\IbexaFormBuilder\FieldType\Form\Value;
use Masilia\IbexaFormBuilder\Form\ActionDispatcher\SubmissionDispatcher;
use Masilia\IbexaFormBuilder\Form\FormContext;
use Masilia\IbexaFormBuilder\Form\FormFactory;
use Masilia\IbexaFormBuilder\Form\PayloadLimits;
use Masilia\IbexaFormBuilder\Form\RedirectAfterSubmission;
use Masilia\IbexaFormBuilder\Form\SubmissionData;
use Masilia\IbexaFormBuilder\Form\TooManySubmissions;
use Masilia\IbexaFormBuilder\Settings\FormBuilderSettings;
use Symfony\Component\HttpFoundation\Exception\BadRequestException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Twig\Environment;

/**
 * The form of a field `masilia_form`, drawn where the page asks for it: the block of the field calls this controller with
 * `render(controller(...))` and the position of the field (content, version, language), as the field of a query does with
 * `ibexa_content::viewAction`.
 *
 * It is a fragment: what a visitor sends is in the main request, and that is the one the form reads.
 *
 * @internal
 */
final class FormController
{
    public const string TEMPLATE = '@ibexadesign/masilia_form/form.html.twig';

    public function __construct(
        private readonly ContentService $contents,
        private readonly FormFactory $forms,
        private readonly FormBuilderSettings $settings,
        private readonly RequestStack $requests,
        private readonly Environment $twig,
        private readonly SubmissionDispatcher $dispatcher,
    ) {
    }

    public function viewAction(int $contentId, int $versionNo, string $fieldIdentifier, string $languageCode): Response
    {
        try {
            $content = $this->contents->loadContent($contentId, [$languageCode], $versionNo);
        } catch (NotFoundException|UnauthorizedException) {
            // what the visitor may not read is not there for them
            throw new NotFoundHttpException(sprintf('There is no form in the content %d.', $contentId));
        }

        $fieldDefinition = $content->getContentType()->getFieldDefinition($fieldIdentifier);
        if ($fieldDefinition === null || $fieldDefinition->fieldTypeIdentifier !== Type::IDENTIFIER) {
            throw new NotFoundHttpException(sprintf('The field "%s" of the content %d is not a form.', $fieldIdentifier, $contentId));
        }

        $value = $content->getFieldValue($fieldIdentifier, $languageCode);
        $definition = $value instanceof Value ? $value->definition : null;
        if (!$this->settings->enabled() || !$definition instanceof FormDefinition || $definition->isEmpty()) {
            return new Response();
        }

        $context = new FormContext($contentId, $fieldDefinition->id, $languageCode, $versionNo);
        $form = $this->forms->create($definition, $context);

        // The page is the main request, and a form of it that was sent is in it.
        $main = $this->requests->getMainRequest();
        $sent = $main?->query->get(RedirectAfterSubmission::QUERY_PARAMETER) === $context->sentToken();
        if ($main !== null) {
            $this->refuseWhatIsTooLarge($main, $context, $definition);
            $form->handleRequest($main);

            if ($form->isSubmitted() && $form->isValid()) {
                try {
                    $this->dispatcher->submit($form, SubmissionData::of($context, $definition));
                } catch (TooManySubmissions $tooMany) {
                    throw new TooManyRequestsHttpException($tooMany->retryAfter, $tooMany->getMessage());
                }
                // the page is about to be replaced by a redirection to the confirmation: this is what it shows if it is not
                $sent = true;
            }
        }

        return new Response($this->twig->render(self::TEMPLATE, [
            'form' => $form->createView(),
            'definition' => $definition,
            'anchor' => $context->anchor(),
            'theme' => $this->settings->formTheme(),
            'sent' => $sent,
        ]));
    }

    /** What is posted for this form is read only if it is no larger than the site lets a form be. */
    private function refuseWhatIsTooLarge(Request $request, FormContext $context, FormDefinition $definition): void
    {
        if (!$request->isMethod('POST') || !$request->request->has($context->formName())) {
            return;
        }

        try {
            $payload = $request->request->all($context->formName());
        } catch (BadRequestException) {
            throw new BadRequestHttpException('The form was not sent as a form is.');
        }

        // a question, the honeypot, the token: the most a form may carry is its questions and those two
        $inputs = count(array_filter($definition->fields, static fn ($field): bool => $field->kind !== 'paragraph'));
        if (!PayloadLimits::within($payload, max($this->settings->maxFields(), $inputs) + 2, $this->settings->maxLength())) {
            throw new BadRequestHttpException('The form is larger than the site allows.');
        }
    }
}
