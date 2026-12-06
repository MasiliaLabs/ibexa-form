<?php

declare(strict_types=1);

namespace Masilia\IbexaForm\Protection;

use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;

/** @internal */
final class ValidChallengeValidator extends ConstraintValidator
{
    public function __construct(private readonly ChallengeVerifier $verifier)
    {
    }

    public function validate(mixed $value, Constraint $constraint): void
    {
        if (!$constraint instanceof ValidChallenge) {
            throw new UnexpectedTypeException($constraint, ValidChallenge::class);
        }

        $verdict = $this->verifier->verify(is_string($value) ? $value : '');
        if ($verdict !== ChallengeVerdict::Valid) {
            $this->context->buildViolation('spam.challenge.'.$verdict->value)->setTranslationDomain(SpamFreeValidator::TRANSLATION_DOMAIN)->addViolation();
        }
    }
}
