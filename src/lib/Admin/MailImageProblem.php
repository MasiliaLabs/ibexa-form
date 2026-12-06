<?php

declare(strict_types=1);

namespace Masilia\IbexaForm\Admin;

use RuntimeException;

/** An image that the admin cannot give to a mail: with the HTTP status that says why (404, 403, 422). */
final class MailImageProblem extends RuntimeException
{
    public function __construct(string $message, public readonly int $status)
    {
        parent::__construct($message);
    }
}
