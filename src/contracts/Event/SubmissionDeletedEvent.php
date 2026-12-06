<?php

declare(strict_types=1);

namespace Masilia\Contracts\IbexaForm\Event;

use Masilia\Contracts\IbexaForm\Submission\Submission;
use Symfony\Contracts\EventDispatcher\Event;

/** A submission has been deleted (the submission is the one that was deleted). */
final class SubmissionDeletedEvent extends Event
{
    public function __construct(public readonly Submission $submission)
    {
    }
}
