<?php

declare(strict_types=1);

namespace Masilia\IbexaFormBuilder\Admin;

use RuntimeException;

/** What the admin sent for the mails of a site is not valid: with the problems, each at the path of the field that has it. */
final class InvalidMailSettings extends RuntimeException
{
    /** @param list<array{path: string, message: string}> $problems */
    public function __construct(public readonly array $problems)
    {
        parent::__construct('The settings of the mails are not valid.');
    }
}
