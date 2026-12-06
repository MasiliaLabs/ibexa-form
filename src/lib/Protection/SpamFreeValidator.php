<?php

declare(strict_types=1);

namespace Masilia\IbexaForm\Protection;

use Masilia\IbexaForm\Settings\FormSettings;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;

/** @internal */
final class SpamFreeValidator extends ConstraintValidator
{
    public const string TRANSLATION_DOMAIN = 'masilia_ibexa_form_front';

    public function __construct(private readonly FormSettings $settings)
    {
    }

    public function validate(mixed $value, Constraint $constraint): void
    {
        if (!$constraint instanceof SpamFree) {
            throw new UnexpectedTypeException($constraint, SpamFree::class);
        }
        if (!is_array($value)) {
            return;
        }

        $texts = [];
        foreach ($constraint->fields as $id) {
            $answer = $value[$id] ?? null;
            if (is_string($answer) && trim($answer) !== '') {
                $texts[] = $answer;
            }
        }

        $problem = (new SpamSignals($this->settings->maxLinks(), $this->settings->blockedWords()))->check($texts);
        if ($problem !== null) {
            $this->context->buildViolation($problem['message'])->setParameters($problem['parameters'])->setTranslationDomain(self::TRANSLATION_DOMAIN)->addViolation();
        }
    }
}
