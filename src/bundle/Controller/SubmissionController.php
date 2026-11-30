<?php

declare(strict_types=1);

namespace Masilia\Bundle\IbexaFormBuilder\Controller;

use DateTimeImmutable;
use DateTimeZone;
use Generator;
use Ibexa\Contracts\AdminUi\Controller\Controller;
use Ibexa\Contracts\AdminUi\Notification\TranslatableNotificationHandlerInterface;
use Ibexa\Contracts\Core\Repository\ContentService;
use Ibexa\Contracts\Core\Repository\Exceptions\NotFoundException;
use Ibexa\Contracts\Core\Repository\Exceptions\UnauthorizedException;
use Ibexa\Contracts\Core\Repository\PermissionResolver;
use Ibexa\Contracts\Core\Repository\Values\Content\Content;
use Ibexa\Contracts\Core\Repository\Values\ContentType\FieldDefinition;
use Ibexa\Core\MVC\Symfony\Security\Authorization\Attribute;
use League\Flysystem\FilesystemOperator;
use Masilia\Contracts\IbexaFormBuilder\Definition\FormDefinition;
use Masilia\Contracts\IbexaFormBuilder\Submission\Submission;
use Masilia\Contracts\IbexaFormBuilder\Submission\SubmissionQuery;
use Masilia\Contracts\IbexaFormBuilder\Submission\SubmissionService;
use Masilia\IbexaFormBuilder\Export\CsvExporter;
use Masilia\IbexaFormBuilder\Export\SubmissionExport;
use Masilia\IbexaFormBuilder\FieldType\Form\Type;
use Masilia\IbexaFormBuilder\FieldType\Form\Value;
use Masilia\IbexaFormBuilder\Pagination\SubmissionAdapter;
use Masilia\IbexaFormBuilder\Settings\FormBuilderSettings;
use Pagerfanta\Pagerfanta;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;

/**
 * The submissions of a form, in the admin: the list with its filters, one submission, the export, the deletion and the files the
 * visitors sent. The service says which forms the user may read; a function of the policy is also asked here, for what the service does
 * not ask (the export).
 *
 * @internal
 */
final class SubmissionController extends Controller
{
    private const int BATCH = 200;
    private const string DELETE_TOKEN = 'masilia_form_delete';
    public const string DOMAIN = 'masilia_ibexa_form_builder';

    public function __construct(
        private readonly SubmissionService $submissions,
        private readonly ContentService $contents,
        private readonly PermissionResolver $permissions,
        private readonly FormBuilderSettings $settings,
        private readonly FilesystemOperator $files,
        private readonly TranslatableNotificationHandlerInterface $notifications,
        private readonly SubmissionExport $export,
        private readonly CsvExporter $csv,
    ) {
    }

    #[Route('/form-submissions/{contentId}', name: 'masilia.form_builder.submission.list', requirements: ['contentId' => '\d+'], methods: ['GET'])]
    public function listAction(int $contentId, Request $request): Response
    {
        $this->denyAccessUnlessGranted(new Attribute('masilia_form', 'read_submissions'));
        [$content, $field] = $this->form($contentId, $request->query->getInt('field'));

        $language = $request->query->getString('language');
        $from = $this->day($request->query->getString('from'), false);
        $to = $this->day($request->query->getString('to'), true);
        $query = static fn (int $limit, int $offset): SubmissionQuery => SubmissionQuery::forForm($contentId, $field->id, $language !== '' ? $language : null, $from, $to, $limit, $offset);

        $pager = new Pagerfanta(new SubmissionAdapter($this->submissions, $query));
        $pager->setMaxPerPage($this->settings->paginationLimit());
        $pager->setCurrentPage(max(1, min($request->query->getInt('page', 1), $pager->getNbPages())));

        return $this->render('@ibexadesign/masilia_form/list.html.twig', [
            'content' => $content,
            'field' => $field,
            'pager' => $pager,
            'languages' => $content->getVersionInfo()->languageCodes,
            'filters' => ['language' => $language, 'from' => $request->query->getString('from'), 'to' => $request->query->getString('to')],
            'delete_token' => self::DELETE_TOKEN,
            'can_export' => $this->permissions->canUser('masilia_form', 'export_submissions', $content->getContentInfo()),
            'can_delete' => $this->permissions->canUser('masilia_form', 'delete_submissions', $content->getContentInfo()),
        ]);
    }

    #[Route('/form-submissions/{contentId}/{id}', name: 'masilia.form_builder.submission.view', requirements: ['contentId' => '\d+', 'id' => '\d+'], methods: ['GET'])]
    public function viewAction(int $contentId, int $id): Response
    {
        $this->denyAccessUnlessGranted(new Attribute('masilia_form', 'read_submissions'));
        $submission = $this->submission($contentId, $id);
        [$content, $field] = $this->form($contentId, $submission->fieldDefinitionId);

        return $this->render('@ibexadesign/masilia_form/view.html.twig', ['content' => $content, 'field' => $field, 'submission' => $submission]);
    }

    #[Route('/form-submissions/{contentId}/export', name: 'masilia.form_builder.submission.export', requirements: ['contentId' => '\d+'], methods: ['GET'])]
    public function exportAction(int $contentId, Request $request): Response
    {
        $this->denyAccessUnlessGranted(new Attribute('masilia_form', 'export_submissions'));
        [$content, $field, $definition] = $this->form($contentId, $request->query->getInt('field'));
        if (!$this->permissions->canUser('masilia_form', 'export_submissions', $content->getContentInfo())) {
            throw new AccessDeniedHttpException('The submissions of this form may not be exported by this user.');
        }

        $pages = fn (): Generator => $this->every($contentId, $field->id);
        $columns = $this->export->columns($definition, $pages());
        $base = array_map(fn (string $key): string => $this->translate($key), ['export.id', 'export.created', 'export.language', 'export.user']);

        $response = new StreamedResponse(function () use ($pages, $columns, $base): void {
            echo CsvExporter::BOM;
            $rows = (function () use ($pages, $columns) {
                foreach ($pages() as $submission) {
                    yield $this->export->row($submission, $columns);
                }
            })();
            foreach ($this->csv->lines($this->export->headers($columns, $base), $rows) as $line) {
                echo $line;
            }
        });
        $response->headers->set('Content-Type', 'text/csv; charset=UTF-8');
        $response->headers->set('Content-Disposition', sprintf('attachment; filename="%s"', $this->fileName($content->getName() ?? 'form').'-'.gmdate('Ymd').'.csv'));
        $response->headers->set('X-Content-Type-Options', 'nosniff');

        return $response;
    }

    #[Route('/form-submissions/{contentId}/delete', name: 'masilia.form_builder.submission.delete', requirements: ['contentId' => '\d+'], methods: ['POST'])]
    public function deleteAction(int $contentId, Request $request): Response
    {
        $this->denyAccessUnlessGranted(new Attribute('masilia_form', 'delete_submissions'));
        if (!$this->isCsrfTokenValid(self::DELETE_TOKEN, $request->request->getString('_token'))) {
            throw new AccessDeniedHttpException('The token of the deletion is not valid.');
        }
        $field = $request->request->getInt('field');

        $deleted = 0;
        $refused = 0;
        foreach (array_unique(array_map('intval', $request->request->all('ids'))) as $id) {
            try {
                $this->submissions->deleteSubmission($this->submission($contentId, $id));
                ++$deleted;
            } catch (UnauthorizedException|NotFoundException|NotFoundHttpException) {
                // one that cannot be deleted does not stop the others; the person is told how many
                ++$refused;
            }
        }
        if ($deleted > 0) {
            $this->notifications->success('flash.deleted', ['%count%' => $deleted], self::DOMAIN);
        }
        if ($refused > 0) {
            $this->notifications->warning('flash.not_deleted', ['%count%' => $refused], self::DOMAIN);
        }

        return $this->redirectToRoute('masilia.form_builder.submission.list', ['contentId' => $contentId] + ($field > 0 ? ['field' => $field] : []));
    }

    #[Route('/form-submissions/{contentId}/{id}/file/{fieldId}', name: 'masilia.form_builder.submission.file', requirements: ['contentId' => '\d+', 'id' => '\d+'], methods: ['GET'])]
    public function fileAction(int $contentId, int $id, string $fieldId): Response
    {
        $this->denyAccessUnlessGranted(new Attribute('masilia_form', 'read_submissions'));
        $submission = $this->submission($contentId, $id);

        // The file is found by the answer, never by a path the request gives: nothing outside of what a visitor sent can be asked for.
        $file = null;
        foreach ($submission->answers as $answer) {
            if ($answer->fieldId === $fieldId && is_array($answer->value) && is_string($answer->value['path'] ?? null)) {
                $file = $answer->value;
            }
        }
        if ($file === null || !$this->files->fileExists($file['path'])) {
            throw new NotFoundHttpException('There is no such file in this submission.');
        }

        $stream = $this->files->readStream($file['path']);
        $response = new StreamedResponse(static function () use ($stream): void {
            fpassthru($stream);
            fclose($stream);
        });
        $response->headers->set('Content-Type', is_string($file['type'] ?? null) && $file['type'] !== '' ? $file['type'] : 'application/octet-stream');
        $response->headers->set('Content-Disposition', sprintf('attachment; filename="%s"', $this->fileName(is_string($file['name'] ?? null) ? $file['name'] : 'file')));
        // what a visitor sent is never to be run by the browser
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Content-Security-Policy', "default-src 'none'; sandbox");

        return $response;
    }

    /**
     * The content, the field of the form (the one asked for, else the first), and what the form is now.
     *
     * @return array{0: Content, 1: FieldDefinition, 2: FormDefinition|null}
     */
    private function form(int $contentId, int $fieldDefinitionId): array
    {
        $content = $this->contents->loadContent($contentId);
        $fields = array_values(array_filter(
            iterator_to_array($content->getContentType()->getFieldDefinitions(), false),
            static fn (FieldDefinition $definition): bool => $definition->fieldTypeIdentifier === Type::IDENTIFIER,
        ));
        $field = null;
        foreach ($fields as $candidate) {
            if ($fieldDefinitionId === 0 || $candidate->id === $fieldDefinitionId) {
                $field = $candidate;
                break;
            }
        }
        if ($field === null) {
            throw new NotFoundHttpException(sprintf('The content %d holds no such form.', $contentId));
        }
        $value = $content->getFieldValue($field->identifier);

        return [$content, $field, $value instanceof Value ? $value->definition : null];
    }

    private function submission(int $contentId, int $id): Submission
    {
        $submission = $this->submissions->loadSubmission($id);
        // a submission is read under the form it belongs to, not under whichever the address says
        if ($submission->contentId !== $contentId) {
            throw new NotFoundHttpException(sprintf('The submission %d is not one of the content %d.', $id, $contentId));
        }

        return $submission;
    }

    /** @return Generator<int, Submission> */
    private function every(int $contentId, int $fieldDefinitionId): Generator
    {
        for ($offset = 0;; $offset += self::BATCH) {
            $page = $this->submissions->findSubmissions(SubmissionQuery::forForm($contentId, $fieldDefinitionId, limit: self::BATCH, offset: $offset));
            yield from $page->items;
            if ($offset + self::BATCH >= $page->totalCount) {
                return;
            }
        }
    }

    /** A day typed in a filter, as the start of the day or its end (UTC); nothing for what is not a day. */
    private function day(string $text, bool $end): ?DateTimeImmutable
    {
        $day = DateTimeImmutable::createFromFormat('!Y-m-d', $text, new DateTimeZone('UTC'));
        if ($day === false || $day->format('Y-m-d') !== $text) {
            return null;
        }

        return $end ? $day->setTime(23, 59, 59) : $day;
    }

    /** A name for a download: letters, digits and a few signs; what a name could do to a header or a path is not allowed. */
    private function fileName(string $name): string
    {
        $clean = preg_replace('/[^A-Za-z0-9._-]+/', '_', $name) ?? 'file';

        return trim($clean, '._') !== '' ? $clean : 'file';
    }

    private function translate(string $key): string
    {
        return $this->container->get('translator')->trans($key, [], self::DOMAIN);
    }
}
