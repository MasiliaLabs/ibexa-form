<?php

declare(strict_types=1);

namespace Masilia\Bundle\IbexaFormBuilder\Controller;

use Ibexa\Contracts\Core\Repository\ContentService;
use Ibexa\Contracts\Core\Repository\Exceptions\NotFoundException;
use Ibexa\Contracts\Core\Repository\Exceptions\UnauthorizedException;
use Ibexa\Contracts\Core\Repository\LocationService;
use Ibexa\Contracts\Core\Repository\Values\Content\Location;
use Masilia\Contracts\IbexaFormBuilder\Definition\Confirmation;
use Masilia\Contracts\IbexaFormBuilder\Definition\FormDefinition;
use Masilia\IbexaFormBuilder\FieldType\Form\Type;
use Masilia\IbexaFormBuilder\FieldType\Form\Value;
use Masilia\IbexaFormBuilder\Form\FormContext;
use Masilia\IbexaFormBuilder\Form\FormFactory;
use Masilia\IbexaFormBuilder\Tab\SubmissionsTab;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Twig\Environment;

/**
 * The form of a field `masilia_form` in the view of a content in the admin: the form as the visitors get it, in the form theme of the
 * admin, with what follows a submission below. It is a picture: the form is disabled (nothing can be sent from the admin, so no
 * submission of the editor), has no token and no honeypot, and never reads the request.
 *
 * The block of the field of the admin calls it with `render(controller(...))` and the position of the field, as the one of the front
 * office calls {@see FormController}.
 *
 * @internal
 */
final class PreviewController
{
    public const string TEMPLATE = '@ibexadesign/masilia_form/preview_form.html.twig';

    public function __construct(
        private readonly ContentService $contents,
        private readonly LocationService $locations,
        private readonly FormFactory $forms,
        private readonly Environment $twig,
    ) {
    }

    public function previewAction(int $contentId, int $versionNo, string $fieldIdentifier, string $languageCode): Response
    {
        try {
            $content = $this->contents->loadContent($contentId, [$languageCode], $versionNo);
        } catch (NotFoundException|UnauthorizedException) {
            throw new NotFoundHttpException(sprintf('There is no form in the content %d.', $contentId));
        }

        $fieldDefinition = $content->getContentType()->getFieldDefinition($fieldIdentifier);
        if ($fieldDefinition === null || $fieldDefinition->fieldTypeIdentifier !== Type::IDENTIFIER) {
            throw new NotFoundHttpException(sprintf('The field "%s" of the content %d is not a form.', $fieldIdentifier, $contentId));
        }

        $value = $content->getFieldValue($fieldIdentifier, $languageCode);
        $definition = $value instanceof Value ? $value->definition : null;
        if (!$definition instanceof FormDefinition || $definition->isEmpty()) {
            // the block of the field says that there is no question yet
            return new Response();
        }

        $form = $this->forms->create(
            $definition,
            new FormContext($contentId, $fieldDefinition->id, $languageCode, $versionNo),
            ['disabled' => true, 'csrf_protection' => false],
        );

        return new Response($this->twig->render(self::TEMPLATE, [
            'form' => $form->createView(),
            'definition' => $definition,
            'content' => $content,
            'confirmation_target' => $this->confirmationTarget($definition),
            'submissions_fragment' => SubmissionsTab::URI_FRAGMENT,
        ]));
    }

    /** The page the visitor is sent to, as far as the editor may see it: a page that is gone or is not theirs to read is just not shown. */
    private function confirmationTarget(FormDefinition $definition): ?Location
    {
        $confirmation = $definition->confirmation;
        if ($confirmation->type !== Confirmation::LOCATION || $confirmation->locationId === null) {
            return null;
        }

        try {
            return $this->locations->loadLocation($confirmation->locationId);
        } catch (NotFoundException|UnauthorizedException) {
            return null;
        }
    }
}
