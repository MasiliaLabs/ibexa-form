<?php

declare(strict_types=1);

namespace Masilia\IbexaFormBuilder\Tab;

use Ibexa\Contracts\AdminUi\Tab\AbstractEventDispatchingTab;
use Ibexa\Contracts\AdminUi\Tab\ConditionalTabInterface;
use Ibexa\Contracts\AdminUi\Tab\OrderedTabInterface;
use Ibexa\Contracts\Core\Repository\Exceptions\UnauthorizedException;
use Ibexa\Contracts\Core\Repository\PermissionResolver;
use Ibexa\Contracts\Core\Repository\Values\ContentType\ContentType;
use Ibexa\Contracts\Core\Repository\Values\ContentType\FieldDefinition;
use Masilia\Contracts\IbexaFormBuilder\Submission\SubmissionQuery;
use Masilia\Contracts\IbexaFormBuilder\Submission\SubmissionService;
use Masilia\IbexaFormBuilder\FieldType\Form\Type;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;

/**
 * The tab "Submissions" of the view of a content that holds a form: how many there are and the latest few, with the way to the page that
 * lists and exports them all (that page has the filters and the pager a tab of the view has no room for).
 *
 * @internal
 */
final class SubmissionsTab extends AbstractEventDispatchingTab implements ConditionalTabInterface, OrderedTabInterface
{
    /** The anchor that opens the tab (`ibexa-tab-location-view-<identifier>`): what a link to the content adds to land on it. */
    public const string URI_FRAGMENT = 'ibexa-tab-location-view-masilia-form-submissions';
    public const string DOMAIN = 'masilia_ibexa_form_builder';
    public const int LATEST = 10;

    public function __construct(
        Environment $twig,
        TranslatorInterface $translator,
        EventDispatcherInterface $eventDispatcher,
        private readonly SubmissionService $submissions,
        private readonly PermissionResolver $permissions,
        private readonly UrlGeneratorInterface $urls,
    ) {
        parent::__construct($twig, $translator, $eventDispatcher);
    }

    public function getIdentifier(): string
    {
        return 'masilia-form-submissions';
    }

    public function getName(): string
    {
        return $this->translator->trans('tab.name', [], self::DOMAIN);
    }

    public function getOrder(): int
    {
        return 850;
    }

    /** Only for a content that has a form, and for a user who has a policy to read the submissions (the service says which forms). */
    public function evaluate(array $parameters): bool
    {
        $contentType = $parameters['contentType'] ?? null;

        return $contentType instanceof ContentType
            && $this->formField($contentType) !== null
            && $this->permissions->hasAccess('masilia_form', 'read_submissions') !== false;
    }

    public function getTemplate(): string
    {
        return '@ibexadesign/masilia_form/tab.html.twig';
    }

    public function getTemplateParameters(array $contextParameters = []): array
    {
        $content = $contextParameters['content'];
        $field = $this->formField($contextParameters['contentType']);
        \assert($field !== null);

        try {
            $list = $this->submissions->findSubmissions(SubmissionQuery::forForm($content->getId(), $field->id, limit: self::LATEST));
        } catch (UnauthorizedException) {
            $list = null;
        }

        return array_replace($contextParameters, [
            'submissions' => $list->items ?? [],
            'total' => $list->totalCount ?? 0,
            'forbidden' => $list === null,
            'list_url' => $this->urls->generate('masilia.form_builder.submission.list', ['contentId' => $content->getId(), 'field' => $field->id]),
            'export_url' => $this->urls->generate('masilia.form_builder.submission.export', ['contentId' => $content->getId(), 'field' => $field->id]),
        ]);
    }

    private function formField(ContentType $contentType): ?FieldDefinition
    {
        foreach ($contentType->getFieldDefinitions() as $definition) {
            if ($definition->fieldTypeIdentifier === Type::IDENTIFIER) {
                return $definition;
            }
        }

        return null;
    }
}
