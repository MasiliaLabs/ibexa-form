<?php

declare(strict_types=1);

namespace Masilia\Contracts\IbexaForm\FieldKind;

/**
 * A kind that protects the form instead of asking a question: it adds a field to the Symfony form (a challenge to solve, say) but gives
 * no answer. Its {@see FieldKind::isInput()} is false, so what keeps, exports and mails the answers leaves it out, and the form factory
 * builds its field all the same.
 */
interface GuardKind extends FieldKind
{
}
