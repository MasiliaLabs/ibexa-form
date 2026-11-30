<?php

declare(strict_types=1);

namespace Masilia\IbexaFormBuilder\Form\Processor;

use Ibexa\ContentForms\Event\FormActionEvent;
use Ibexa\Contracts\Core\Repository\PermissionResolver;
use Ibexa\Contracts\Core\SiteAccess\ConfigResolverInterface;
use Ibexa\Core\MVC\Symfony\SiteAccess\SiteAccessServiceInterface;
use League\Flysystem\FilesystemOperator;
use Masilia\Contracts\IbexaFormBuilder\FieldKind\FieldKindRegistry;
use Masilia\Contracts\IbexaFormBuilder\Submission\Answer;
use Masilia\Contracts\IbexaFormBuilder\Submission\SubmissionCreateStruct;
use Masilia\Contracts\IbexaFormBuilder\Submission\SubmissionService;
use Masilia\IbexaFormBuilder\Form\ActionDispatcher\SubmissionDispatcher;
use Masilia\IbexaFormBuilder\Form\SubmissionData;
use Masilia\IbexaFormBuilder\Settings\FormBuilderSettings;
use RuntimeException;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Throwable;

/**
 * Turns what the visitor sent into answers (each kind says how), writes the files they sent, and keeps the submission when the form
 * asks for it. The answers go on to the next processors as the payload `answers`, the kept submission as `submission`.
 *
 * A file goes to a filesystem outside of `public/`: the answer holds its path, and the admin serves it to who may read the submissions.
 *
 * @internal
 */
final readonly class StoreSubmissionProcessor implements EventSubscriberInterface
{
    public const string PAYLOAD_ANSWERS = 'answers';
    public const string PAYLOAD_SUBMISSION = 'submission';

    public function __construct(
        private FieldKindRegistry $kinds,
        private SubmissionService $submissions,
        private FilesystemOperator $files,
        private SiteAccessServiceInterface $siteAccesses,
        private PermissionResolver $permissions,
        private ConfigResolverInterface $config,
        private FormBuilderSettings $settings,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [SubmissionDispatcher::EVENT => ['onSubmit', 50]];
    }

    public function onSubmit(FormActionEvent $event): void
    {
        if ($event->hasPayload(GuardProcessor::PAYLOAD_SKIP)) {
            return;
        }

        $data = $event->getData();
        \assert($data instanceof SubmissionData);

        $written = [];
        try {
            $answers = $this->answers($event, $data, $written);
            $event->setPayload(self::PAYLOAD_ANSWERS, $answers);

            if ($data->definition->store) {
                $context = $data->context;
                $event->setPayload(self::PAYLOAD_SUBMISSION, $this->submissions->createSubmission(new SubmissionCreateStruct(
                    $context->contentId,
                    $context->fieldDefinitionId,
                    $context->languageCode,
                    $context->versionNo,
                    $this->siteAccesses->getCurrent()->name ?? 'default',
                    $this->userId(),
                    $answers,
                )));
            }
        } catch (Throwable $e) {
            // the submission is not kept: the files that were written for it would stay with no one to delete them
            foreach ($written as $path) {
                $this->files->delete($path);
            }

            throw $e;
        }
    }

    /**
     * @param list<string> $written The paths of the files written, filled in
     *
     * @return list<Answer>
     */
    private function answers(FormActionEvent $event, SubmissionData $data, array &$written): array
    {
        $answers = [];
        foreach ($data->definition->fields as $field) {
            if (!$this->kinds->has($field->kind) || !$event->getForm()->has($field->id)) {
                continue;
            }
            $kind = $this->kinds->get($field->kind);
            if (!$kind->isInput()) {
                continue;
            }

            $value = $event->getForm()->get($field->id)->getData();
            $answer = $kind->toAnswer($value, $field);

            if ($value instanceof UploadedFile && is_array($answer->value) && $this->isWorthKeeping($value, $data)) {
                $path = $this->write($value, $data->context->contentId);
                $written[] = $path;
                $answer = new Answer($answer->fieldId, $answer->kind, $answer->label, [...$answer->value, 'path' => $path]);
            }

            $answers[] = $answer;
        }

        return $answers;
    }

    /**
     * A file is written for a submission that is kept. For one that is only mailed it is written only to go with the mail: when there is
     * someone to write to, and it is small enough to be attached; otherwise it would stay on the disk with no row to say so, and no
     * purge, no deletion of the content, would ever find it. What is not written is still named in the answer.
     */
    private function isWorthKeeping(UploadedFile $file, SubmissionData $data): bool
    {
        if ($data->definition->store) {
            return true;
        }

        return $data->definition->notifications->recipients !== [] && (int) $file->getSize() <= $this->settings->attachMaxSize();
    }

    /** The name of the file the visitor sent is only kept as what it was called: the file is stored under a name of ours. */
    private function write(UploadedFile $file, int $contentId): string
    {
        $path = sprintf('%d/%s/%s.%s', $contentId, gmdate('Ymd'), bin2hex(random_bytes(12)), $file->guessExtension() ?? 'bin');

        $stream = fopen($file->getPathname(), 'rb');
        if ($stream === false) {
            throw new RuntimeException('The file that was sent cannot be read.');
        }
        try {
            $this->files->writeStream($path, $stream);
        } finally {
            fclose($stream);
        }

        return $path;
    }

    /** The user who sent the form; null for a visitor who is not logged in (the anonymous user of the site). */
    private function userId(): ?int
    {
        $id = $this->permissions->getCurrentUserReference()->getUserId();

        return $id === (int) $this->config->getParameter('anonymous_user_id') ? null : $id;
    }
}
