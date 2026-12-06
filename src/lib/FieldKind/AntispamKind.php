<?php

declare(strict_types=1);

namespace Masilia\IbexaForm\FieldKind;

use LogicException;
use Masilia\Contracts\IbexaForm\Definition\FormField;
use Masilia\Contracts\IbexaForm\FieldKind\GuardKind;
use Masilia\Contracts\IbexaForm\Submission\Answer;
use Masilia\IbexaForm\Form\Type\ChallengeType;
use Masilia\IbexaForm\Protection\ValidChallenge;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * The anti-spam question: a challenge the visitor's browser solves (proof of work, no third party, no cookie). It is not an answer: it
 * is not kept, not exported and not mailed. The editor puts it where the box should be, usually before the button to send.
 *
 * @internal
 */
final class AntispamKind extends AbstractKind implements GuardKind
{
    public const string IDENTIFIER = 'antispam';

    public function identifier(): string
    {
        return self::IDENTIFIER;
    }

    public function isInput(): bool
    {
        return false;
    }

    protected function formType(FormField $field): string
    {
        return ChallengeType::class;
    }

    public function settingsConstraints(): Assert\Collection
    {
        return self::settingsOf(['invisible' => new Assert\Type('bool')]);
    }

    public function buildFormField(FormBuilderInterface $builder, FormField $field, string $name): void
    {
        $builder->add($name, $this->formType($field), [
            'invisible' => ($field->settings['invisible'] ?? false) === true,
            'constraints' => [new ValidChallenge()],
        ]);
    }

    public function toAnswer(mixed $data, FormField $field): Answer
    {
        throw new LogicException('The anti-spam question has no answer.');
    }

    public function describe(): array
    {
        return $this->description(150, 'shield', settings: [self::setting('invisible', 'boolean', false)]);
    }
}
