<?php

declare(strict_types=1);

namespace Masilia\IbexaFormBuilder\Notification;

/**
 * What the worker needs to tell of a submission: self-contained, since it is read later and elsewhere (what the site said at the time of
 * the submission is in it: the sender, the limit for the attachments). Plain values only: it goes through the queue.
 *
 * @internal
 */
final readonly class SubmissionNotificationMessage
{
    /**
     * @param list<array{fieldId: string, kind: string, label: string, value: mixed}> $answers       In the order of the questions
     * @param list<string>                                                            $recipients    Who is told of each submission
     * @param string|null                                                             $replyTo       The address the visitor gave (the answer to `replyToField`)
     * @param bool                                                                    $kept          The submission is in the table: the files stay; if not, they go once sent
     * @param int                                                                     $attachMaxSize In bytes: the files up to this size are attached
     */
    public function __construct(
        public int $contentId,
        public int $fieldDefinitionId,
        public string $languageCode,
        public ?int $submissionId,
        public array $answers,
        public array $recipients,
        public string $subject,
        public ?string $replyTo,
        public bool $copyToSubmitter,
        public ?string $from,
        public int $attachMaxSize,
        public bool $adminNotification,
        public bool $kept,
    ) {
    }

    /**
     * The paths of the files that came with the submission.
     *
     * @return list<string>
     */
    public function files(): array
    {
        $paths = [];
        foreach ($this->answers as $answer) {
            if (is_array($answer['value']) && is_string($answer['value']['path'] ?? null)) {
                $paths[] = $answer['value']['path'];
            }
        }

        return $paths;
    }
}
