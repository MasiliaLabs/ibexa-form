<?php

declare(strict_types=1);

namespace Masilia\IbexaFormBuilder\Mail;

/**
 * What the layout of a mail is given for a site: the tokens (all of them, ready to be written in the style) and the texts that the site
 * wrote, in the language of the mail.
 *
 * @internal
 */
final readonly class MailView
{
    /**
     * @param array<string, string> $tokens
     * @param array<string, string> $texts
     */
    public function __construct(public array $tokens, public array $texts)
    {
    }
}
