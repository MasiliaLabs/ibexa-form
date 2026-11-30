<?php

declare(strict_types=1);

namespace Masilia\Contracts\IbexaFormBuilder\Event;

use Masilia\Contracts\IbexaFormBuilder\Submission\Submission;
use Symfony\Contracts\EventDispatcher\Event;

/** A submission has been kept. */
final class SubmissionCreatedEvent extends Event
{
    public function __construct(public readonly Submission $submission)
    {
    }
}
