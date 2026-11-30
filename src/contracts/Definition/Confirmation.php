<?php

declare(strict_types=1);

namespace Masilia\Contracts\IbexaFormBuilder\Definition;

/** What the visitor sees once the form is sent: a message on the page, or another page of the site. */
final readonly class Confirmation
{
    public const string MESSAGE = 'message';
    public const string LOCATION = 'location';

    /**
     * @param self::MESSAGE|self::LOCATION $type
     */
    public function __construct(
        public string $type = self::MESSAGE,
        public string $message = '',
        public ?int $locationId = null,
    ) {
    }
}
