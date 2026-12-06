<?php

declare(strict_types=1);

namespace Masilia\Bundle\IbexaForm\Controller;

use Ibexa\Contracts\Core\Repository\ContentService;
use Ibexa\Contracts\Core\Repository\Exceptions\NotFoundException;
use Ibexa\Contracts\Core\Repository\Exceptions\UnauthorizedException;
use Masilia\Contracts\IbexaForm\Definition\FormDefinition;
use Masilia\IbexaForm\FieldType\Form\Type;
use Masilia\IbexaForm\FieldType\Form\Value;
use Masilia\IbexaForm\Form\ActionDispatcher\SubmissionDispatcher;
use Masilia\IbexaForm\Form\FormContext;
use Masilia\IbexaForm\Form\FormFactory;
use Masilia\IbexaForm\Form\PayloadLimits;
use Masilia\IbexaForm\Form\RedirectAfterSubmission;
use Masilia\IbexaForm\Form\SubmissionData;
use Masilia\IbexaForm\Form\TooManySubmissions;
use Masilia\IbexaForm\Settings\FormSettings;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Exception\BadRequestException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Contracts\Translation\TranslatorInterface;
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
final readonly class FormController
{
    public const string TEMPLATE = '@ibexadesign/masilia_form/form.html.twig';

    public function __construct(
        private ContentService $contents,
        private FormFactory $forms,
        private FormSettings $settings,
        private RequestStack $requests,
        private Environment $twig,
        private SubmissionDispatcher $dispatcher,
        private TranslatorInterface $translator,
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

        // The page is the main request, and a form of it that was sent is in it. A fragment cannot answer 4xx (the page would lose its form
        // or fail as a whole): what the visitor must change is said in the form, which is drawn again.
        $main = $this->requests->getMainRequest();
        $sent = $main?->query->get(RedirectAfterSubmission::QUERY_PARAMETER) === $context->sentToken();
        if ($main !== null) {
            if ($this->isTooLarge($main, $context, $definition)) {
                $form->addError(new FormError($this->translator->trans('form.error.too_large', [], 'masilia_ibexa_form_front')));
            } else {
                $form->handleRequest($main);
            }

            if ($form->isSubmitted() && $form->isValid()) {
                try {
                    $this->dispatcher->submit($form, SubmissionData::of($context, $definition));
                    // the page is about to be replaced by a redirection to the confirmation: this is what it shows if it is not
                    $sent = true;
                } catch (TooManySubmissions $tooMany) {
                    $minutes = max(1, (int) ceil($tooMany->retryAfter / 60));
                    $form->addError(new FormError($this->translator->trans('form.error.too_many', ['%minutes%' => $minutes], 'masilia_ibexa_form_front')));
                }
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

    /**
     * What is posted for this form is read only if it is no larger than the site lets a form be. A line break goes through the browser as
     * two characters and is counted as one; a question that allows more than the site does is let through up to what it allows (its own
     * rule is checked when the form is read).
     */
    private function isTooLarge(Request $request, FormContext $context, FormDefinition $definition): bool
    {
        if (!$request->isMethod('POST') || !$request->request->has($context->formName())) {
            return false;
        }

        try {
            $payload = $request->request->all($context->formName());
        } catch (BadRequestException) {
            // not a form sent by a browser: nobody is told anything
            throw new BadRequestHttpException('The form was not sent as a form is.');
        }

        // a question, the honeypot, the token: the most a form may carry is its questions and those two
        $inputs = count(array_filter($definition->fields, static fn ($field): bool => $field->kind !== 'paragraph'));
        $longest = $this->settings->maxLength();
        foreach ($definition->fields as $field) {
            $own = $field->settings['maxLength'] ?? null;
            if (is_numeric($own)) {
                $longest = max($longest, (int) $own);
            }
        }

        return !PayloadLimits::within($payload, max($this->settings->maxFields(), $inputs) + 2, $longest);
    }
}
