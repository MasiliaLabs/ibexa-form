<?php

declare(strict_types=1);

namespace Masilia\Contracts\IbexaFormBuilder\Definition;

/** Who is told of a submission, and how. */
final readonly class Notifications
{
    /**
     * @param list<string> $recipients      The addresses that receive each submission
     * @param string|null  $replyToField    Id of the question whose answer (an e-mail address) is the reply-to of the mail
     * @param bool         $copyToSubmitter The visitor receives a copy at the address of $replyToField
     */
    public function __construct(
        public array $recipients = [],
        public string $subject = '',
        public ?string $replyToField = null,
        public bool $copyToSubmitter = false,
    ) {
    }
}
