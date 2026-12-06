<?php

declare(strict_types=1);

namespace Masilia\IbexaForm\Tests\Support;

use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidatorFactory;
use Symfony\Component\Validator\ConstraintValidatorFactoryInterface;
use Symfony\Component\Validator\ConstraintValidatorInterface;

/** The validators of the package need services (the settings, the verifier of the challenges): the container gives them in the application, this gives them to the tests. */
final readonly class TestValidatorFactory implements ConstraintValidatorFactoryInterface
{
    /** @param array<class-string<Constraint>, ConstraintValidatorInterface> $validators The validator of each constraint of the package */
    public function __construct(private array $validators, private ConstraintValidatorFactory $default = new ConstraintValidatorFactory())
    {
    }

    public function getInstance(Constraint $constraint): ConstraintValidatorInterface
    {
        return $this->validators[$constraint::class] ?? $this->default->getInstance($constraint);
    }
}
