<?php

declare(strict_types=1);

namespace Masilia\IbexaFormBuilder\EventListener;

use League\Flysystem\FilesystemOperator;
use Masilia\Contracts\IbexaFormBuilder\Event\SubmissionDeletedEvent;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Throwable;

/**
 * The files that visitors sent go with their submission, however it was deleted (an editor, the purge, the content): nothing is
 * left on the disk that no page of the admin can show.
 *
 * @internal
 */
final readonly class FilesCleanupSubscriber implements EventSubscriberInterface
{
    public function __construct(private FilesystemOperator $files, private LoggerInterface $logger)
    {
    }

    public static function getSubscribedEvents(): array
    {
        return [SubmissionDeletedEvent::class => 'onSubmissionDeleted'];
    }

    public function onSubmissionDeleted(SubmissionDeletedEvent $event): void
    {
        foreach ($event->submission->answers as $answer) {
            $path = is_array($answer->value) ? ($answer->value['path'] ?? null) : null;
            if (!is_string($path) || $path === '') {
                continue;
            }
            try {
                $this->files->delete($path);
            } catch (Throwable $e) {
                // the submission is already gone: the file that stays is logged, not a reason to fail the deletion
                $this->logger->warning('A file of a deleted submission could not be deleted.', ['path' => $path, 'exception' => $e]);
            }
        }
    }
}
