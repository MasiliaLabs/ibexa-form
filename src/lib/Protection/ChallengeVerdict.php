<?php

declare(strict_types=1);

namespace Masilia\IbexaForm\Protection;

/** What a visitor's answer to the challenge of the anti-spam question is worth. @internal */
enum ChallengeVerdict: string
{
    case Valid = 'valid';
    /** Nothing was sent: the script of the widget did not run. */
    case Missing = 'missing';
    /** Not a challenge of ours, or not solved. */
    case Invalid = 'invalid';
    case Expired = 'expired';
    /** Sent before the minimum delay. */
    case TooFast = 'too_fast';
    /** The challenge was already used for a submission. */
    case Replayed = 'replayed';
}
