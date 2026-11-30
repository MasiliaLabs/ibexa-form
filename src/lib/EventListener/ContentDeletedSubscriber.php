<?php

declare(strict_types=1);

namespace Masilia\IbexaFormBuilder\EventListener;

use Ibexa\Contracts\Core\Repository\Events\Content\DeleteContentEvent;
use Ibexa\Contracts\Core\Repository\Events\Trash\DeleteTrashItemEvent;
use Ibexa\Contracts\Core\Repository\Events\Trash\EmptyTrashEvent;
use Ibexa\Contracts\Core\Repository\Values\Content\ContentInfo;
use Masilia\Contracts\IbexaFormBuilder\Submission\SubmissionService;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * A content that is gone for good takes its submissions with it: they were sent to a form that no longer exists, and they are personal
 * data nobody can read any more. A content in the trash is not gone (it can be restored): only what is deleted from the trash, or
 * deleted outright, is.
 *
 * @internal
 */
final readonly class ContentDeletedSubscriber implements EventSubscriberInterface
{
    public function __construct(private SubmissionService $submissions)
    {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            DeleteContentEvent::class => 'onContentDeleted',
            DeleteTrashItemEvent::class => 'onTrashItemDeleted',
            EmptyTrashEvent::class => 'onTrashEmptied',
        ];
    }

    public function onContentDeleted(DeleteContentEvent $event): void
    {
        $this->submissions->deleteSubmissionsOf($event->getContentInfo());
    }

    public function onTrashItemDeleted(DeleteTrashItemEvent $event): void
    {
        $result = $event->getResult();
        // the content stays when it has another location: nothing is gone
        if ($result->contentRemoved === true) {
            $this->forget($result->contentId);
        }
    }

    public function onTrashEmptied(EmptyTrashEvent $event): void
    {
        foreach ($event->getResultList()->items as $result) {
            if ($result->contentRemoved === true) {
                $this->forget($result->contentId);
            }
        }
    }

    private function forget(int $contentId): void
    {
        $this->submissions->deleteSubmissionsOf(new ContentInfo(['id' => $contentId]));
    }
}
