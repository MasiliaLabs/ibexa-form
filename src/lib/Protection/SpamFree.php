<?php

declare(strict_types=1);

namespace Masilia\IbexaForm\Protection;

use Symfony\Component\Validator\Attribute\HasNamedArguments;
use Symfony\Component\Validator\Constraint;

/**
 * On the form as a whole: the text answers (the questions named here) hold no more links than the site allows and none of the words it
 * refuses. The visitor is told, so that a person who is wrongly stopped can write the message again.
 *
 * @internal
 */
final class SpamFree extends Constraint
{
    /** The kinds of question whose answer is a text that someone typed. */
    public const array KINDS = ['text', 'textarea'];

    /** @param list<string> $fields The ids of the questions to look at */
    #[HasNamedArguments]
    public function __construct(public readonly array $fields = [], ?array $groups = null, mixed $payload = null)
    {
        parent::__construct(null, $groups, $payload);
    }
}
