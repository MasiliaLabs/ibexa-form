<?php

declare(strict_types=1);

namespace Masilia\IbexaForm\Protection;

use Symfony\Component\Validator\Constraint;

/** On the field of the anti-spam question: what the widget put in it is a challenge of ours, solved, in time and never used before. @internal */
final class ValidChallenge extends Constraint
{
}
