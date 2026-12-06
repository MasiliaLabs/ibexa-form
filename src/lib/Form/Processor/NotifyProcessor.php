<?php

declare(strict_types=1);

namespace Masilia\IbexaForm\Form\Processor;

use Ibexa\ContentForms\Event\FormActionEvent;
use InvalidArgumentException;
use League\Flysystem\FilesystemOperator;
use Masilia\Contracts\IbexaForm\Definition\FormDefinition;
use Masilia\Contracts\IbexaForm\Submission\Answer;
use Masilia\Contracts\IbexaForm\Submission\Submission;
use Masilia\IbexaForm\FieldKind\AntispamKind;
use Masilia\IbexaForm\Form\ActionDispatcher\SubmissionDispatcher;
use Masilia\IbexaForm\Form\SubmissionData;
use Masilia\IbexaForm\Notification\SubmissionNotificationMessage;
use Masilia\IbexaForm\Settings\FormSettings;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Mime\Address;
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
        private FormSettings $settings,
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
        $copyAsked = $notifications->copyToSubmitter && $replyTo !== null;
        $copy = $copyAsked && $this->isProtected($data->definition);
        if ($copyAsked && !$copy) {
            $this->logger->notice('The copy to the visitor is not sent: the form has no anti-spam question and the site has no rate_limit, so a robot could make the site write to any address.', ['contentId' => $data->context->contentId]);
        }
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
            if ($answer->fieldId === $fieldId && is_string($answer->value) && self::isAddress($answer->value)) {
                return $answer->value;
            }
        }

        return null;
    }

    /** An address the mailer will take: the one that goes in the mail is checked with the class that writes it, not with a looser rule. */
    private static function isAddress(string $value): bool
    {
        try {
            new Address($value);
        } catch (InvalidArgumentException) {
            return false;
        }

        return true;
    }

    /**
     * The copy writes to an address that the visitor typed, with what the visitor typed in it: without something that stops robots, the site
     * would be a relay of spam. The question of the anti-spam in the form, or a limit of submissions in the site, is that something.
     */
    private function isProtected(FormDefinition $definition): bool
    {
        if ($this->settings->rateLimit() !== null) {
            return true;
        }
        foreach ($definition->fields as $field) {
            if ($field->kind === AntispamKind::IDENTIFIER) {
                return true;
            }
        }

        return false;
    }
}
