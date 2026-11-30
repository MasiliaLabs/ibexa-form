<?php

declare(strict_types=1);

namespace Masilia\IbexaFormBuilder\Submission;

use Ibexa\Contracts\Core\Repository\ContentService;
use Ibexa\Contracts\Core\Repository\Exceptions\NotFoundException as RepositoryNotFoundException;
use Ibexa\Contracts\Core\Repository\PermissionResolver;
use Ibexa\Contracts\Core\Repository\Values\Content\ContentInfo;
use Ibexa\Core\Base\Exceptions\NotFoundException;
use Ibexa\Core\Base\Exceptions\UnauthorizedException;
use Masilia\Contracts\IbexaFormBuilder\Event\SubmissionCreatedEvent;
use Masilia\Contracts\IbexaFormBuilder\Event\SubmissionDeletedEvent;
use Masilia\Contracts\IbexaFormBuilder\Submission\Submission;
use Masilia\Contracts\IbexaFormBuilder\Submission\SubmissionCreateStruct;
use Masilia\Contracts\IbexaFormBuilder\Submission\SubmissionList;
use Masilia\Contracts\IbexaFormBuilder\Submission\SubmissionQuery;
use Masilia\Contracts\IbexaFormBuilder\Submission\SubmissionService;
use Masilia\IbexaFormBuilder\Persistence\SubmissionHandler;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * The submissions, for the user who is asking: what the handler keeps, behind the policies of the module "masilia_form" and the right
 * to read the content of the form.
 *
 * A policy of the module may be limited (to a section, a subtree): it is asked about the content of the form, as Ibexa does for its
 * own modules. A query that does not say which contents it reads is answered only to someone whose policy has no limitation.
 *
 * @internal
 */
final readonly class PermissionAwareSubmissionService implements SubmissionService
{
    public const string MODULE = 'masilia_form';
    public const string READ = 'read_submissions';
    public const string DELETE = 'delete_submissions';

    private const int BATCH = 200;

    public function __construct(
        private SubmissionHandler $handler,
        private PermissionResolver $permissions,
        private ContentService $contents,
        private EventDispatcherInterface $events,
    ) {
    }

    /** A visitor sends a form that passed its validation: no right of Ibexa is asked of them. */
    public function createSubmission(SubmissionCreateStruct $struct): Submission
    {
        $submission = $this->handler->create($struct);
        $this->events->dispatch(new SubmissionCreatedEvent($submission));

        return $submission;
    }

    public function loadSubmission(int $id): Submission
    {
        $submission = $this->handler->load($id) ?? throw new NotFoundException('submission', $id);
        $this->denyUnless(self::READ, $submission->contentId);

        return $submission;
    }

    public function findSubmissions(SubmissionQuery $query): SubmissionList
    {
        $this->denyUnlessQuery(self::READ, $query);

        return $this->handler->find($query);
    }

    public function countSubmissions(SubmissionQuery $query): int
    {
        $this->denyUnlessQuery(self::READ, $query);

        return $this->handler->count($query);
    }

    public function deleteSubmission(Submission $submission): void
    {
        // What is deleted and what is checked is what is stored, not what the caller holds in its hand.
        $stored = $this->handler->load($submission->id) ?? throw new NotFoundException('submission', $submission->id);
        $this->denyUnless(self::DELETE, $stored->contentId);

        $this->handler->delete($stored->id);
        $this->events->dispatch(new SubmissionDeletedEvent($stored));
    }

    /** The content has been deleted: no right is asked, the one who deleted it was allowed to. Each submission is announced before it goes. */
    public function deleteSubmissionsOf(ContentInfo $contentInfo): int
    {
        $count = 0;
        while (($page = $this->handler->find(SubmissionQuery::forForm($contentInfo->id, limit: self::BATCH)))->items !== []) {
            foreach ($page->items as $submission) {
                $this->handler->delete($submission->id);
                $this->events->dispatch(new SubmissionDeletedEvent($submission));
                ++$count;
            }
        }

        return $count;
    }

    private function denyUnlessQuery(string $function, SubmissionQuery $query): void
    {
        $contentIds = QueryScope::contentIds($query);
        if ($contentIds === null) {
            // the rows could be of any content: only a policy that is not limited covers that
            $this->denyUnlessUnrestricted($function);

            return;
        }

        foreach ($contentIds as $contentId) {
            $this->denyUnless($function, $contentId);
        }
    }

    private function denyUnlessUnrestricted(string $function): void
    {
        if ($this->permissions->hasAccess(self::MODULE, $function) !== true) {
            throw new UnauthorizedException(self::MODULE, $function);
        }
    }

    private function denyUnless(string $function, int $contentId): void
    {
        if ($this->permissions->hasAccess(self::MODULE, $function) === true) {
            return;
        }

        try {
            $info = $this->contents->loadContentInfo($contentId);
        } catch (RepositoryNotFoundException) {
            // the content is gone and so is what it was: nothing a limited policy can speak for
            throw new UnauthorizedException(self::MODULE, $function, ['contentId' => $contentId]);
        }

        if (!$this->permissions->canUser(self::MODULE, $function, $info) || !$this->permissions->canUser('content', 'read', $info)) {
            throw new UnauthorizedException(self::MODULE, $function, ['contentId' => $contentId]);
        }
    }
}
