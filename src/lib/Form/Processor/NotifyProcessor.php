<?php

declare(strict_types=1);

namespace Masilia\IbexaFormBuilder\Form\Processor;

use Ibexa\ContentForms\Event\FormActionEvent;
use League\Flysystem\FilesystemOperator;
use Masilia\Contracts\IbexaFormBuilder\Submission\Answer;
use Masilia\Contracts\IbexaFormBuilder\Submission\Submission;
use Masilia\IbexaFormBuilder\Form\ActionDispatcher\SubmissionDispatcher;
use Masilia\IbexaFormBuilder\Form\SubmissionData;
use Masilia\IbexaFormBuilder\Notification\SubmissionNotificationMessage;
use Masilia\IbexaFormBuilder\Settings\FormBuilderSettings;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\Messenger\MessageBusInterface;
use Throwable;

/**
 * Hands what the visitor sent to the queue, to be told to the people the form names. The submission is already kept: if the queue
 * cannot take the message, that is logged and the visitor still has sent their form.
 *
 * @internal
 */
final readonly class NotifyProcessor implements EventSubscriberInterface
{
    public function __construct(
        private MessageBusInterface $bus,
        private FormBuilderSettings $settings,
        private LoggerInterface $logger,
        private FilesystemOperator $files,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [SubmissionDispatcher::EVENT => ['onSubmit', 20]];
    }

    public function onSubmit(FormActionEvent $event): void
    {
        if ($event->hasPayload(GuardProcessor::PAYLOAD_SKIP) || !$event->hasPayload(StoreSubmissionProcessor::PAYLOAD_ANSWERS)) {
            return;
        }

        $data = $event->getData();
        \assert($data instanceof SubmissionData);
        /** @var list<Answer> $answers */
        $answers = $event->getPayload(StoreSubmissionProcessor::PAYLOAD_ANSWERS);
        $notifications = $data->definition->notifications;

        $replyTo = $this->replyTo($answers, $notifications->replyToField);
        $copy = $notifications->copyToSubmitter && $replyTo !== null;
        $adminNotification = $this->settings->adminNotification();
        $submission = $event->hasPayload(StoreSubmissionProcessor::PAYLOAD_SUBMISSION) ? $event->getPayload(StoreSubmissionProcessor::PAYLOAD_SUBMISSION) : null;
        if ($notifications->recipients === [] && !$copy && !$adminNotification) {
            $this->discardFiles($answers, $submission);

            return;
        }

        try {
            $this->bus->dispatch(new SubmissionNotificationMessage(
                $data->context->contentId,
                $data->context->fieldDefinitionId,
                $data->context->languageCode,
                $submission instanceof Submission ? $submission->id : null,
                array_map(static fn (Answer $a): array => ['fieldId' => $a->fieldId, 'kind' => $a->kind, 'label' => $a->label, 'value' => $a->value], $answers),
                $notifications->recipients,
                $notifications->subject,
                $replyTo,
                $copy,
                $this->settings->fromAddress(),
                $this->settings->attachMaxSize(),
                $adminNotification,
                $submission instanceof Submission,
            ));
        } catch (Throwable $e) {
            $this->logger->error('A submission of a form could not be handed to the queue: nobody was told of it.', [
                'contentId' => $data->context->contentId,
                'submissionId' => $submission instanceof Submission ? $submission->id : null,
                'exception' => $e,
            ]);
            $this->discardFiles($answers, $submission);
        }
    }

    /** What nobody will be told of, and no row keeps, has no reason to stay on the disk: a submission that is kept keeps its files. */
    /** @param list<Answer> $answers */
    private function discardFiles(array $answers, mixed $submission): void
    {
        if ($submission instanceof Submission) {
            return;
        }
        foreach ($answers as $answer) {
            $path = is_array($answer->value) ? ($answer->value['path'] ?? null) : null;
            if (is_string($path) && $path !== '') {
                $this->files->delete($path);
            }
        }
    }

    /**
     * The address the visitor gave in the question the form names; nothing when there is none or it is not an address.
     *
     * @param list<Answer> $answers
     */
    private function replyTo(array $answers, ?string $fieldId): ?string
    {
        if ($fieldId === null) {
            return null;
        }
        foreach ($answers as $answer) {
            if ($answer->fieldId === $fieldId && is_string($answer->value) && filter_var($answer->value, FILTER_VALIDATE_EMAIL) !== false) {
                return $answer->value;
            }
        }

        return null;
    }
}
