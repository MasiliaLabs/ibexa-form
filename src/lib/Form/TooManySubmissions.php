<?php

declare(strict_types=1);

namespace Masilia\IbexaFormBuilder\Form;

use RuntimeException;

/** A visitor has sent more forms than the site lets it in the interval. The bundle turns it into a 429. @internal */
final class TooManySubmissions extends RuntimeException
{
    public function __construct(public readonly int $retryAfter)
    {
        parent::__construct(sprintf('Too many submissions: try again in %d seconds.', $retryAfter));
    }
}
