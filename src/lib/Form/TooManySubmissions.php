<?php

declare(strict_types=1);

namespace Masilia\IbexaForm\Form;

use RuntimeException;

/** A visitor has sent more forms than the site lets it in the interval. The controller tells the visitor, in the form. @internal */
final class TooManySubmissions extends RuntimeException
{
    public function __construct(public readonly int $retryAfter)
    {
        parent::__construct(sprintf('Too many submissions: try again in %d seconds.', $retryAfter));
    }
}
