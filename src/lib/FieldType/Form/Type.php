<?php

declare(strict_types=1);

namespace Masilia\IbexaForm\FieldType\Form;

use Ibexa\Contracts\Core\FieldType\Generic\Type as GenericType;
use Ibexa\Contracts\Core\FieldType\Value as ValueInterface;
use Ibexa\Contracts\Core\FieldType\ValueSerializerInterface;
use Ibexa\Contracts\Core\Repository\Values\ContentType\FieldDefinition;
use Masilia\Contracts\IbexaForm\Definition\Confirmation;
use Masilia\Contracts\IbexaForm\Definition\FormDefinition;
use Masilia\Contracts\IbexaForm\FieldKind\FieldKindRegistry;
use Masilia\Contracts\IbexaForm\FieldKind\GuardKind;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\ConstraintViolation;
use Symfony\Component\Validator\ConstraintViolationInterface;
use Symfony\Component\Validator\ConstraintViolationList;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * The field type `masilia_form`: the definition of a form (questions, steps, confirmation, notifications) as the value of a field.
 *
 * It is a generic field type: Ibexa stores the hash as JSON (`SerializableConverter`, no converter of our own) and the content keeps
 * its versions, drafts, translations and rights. The value is not indexed.
 *
 * @internal
 */
final class Type extends GenericType
{
    public const string IDENTIFIER = 'masilia_form';

    /** What an id (of a step or a question) may be: it is kept in the answers, so it stays simple. */
    private const string ID_PATTERN = '/^[A-Za-z][A-Za-z0-9_-]{0,63}$/';

    public function __construct(
        ValueSerializerInterface $serializer,
        ValidatorInterface $validator,
        private readonly FieldKindRegistry $kinds,
    ) {
        parent::__construct($serializer, $validator);
    }

    public function getFieldTypeIdentifier(): string
    {
        return self::IDENTIFIER;
    }

    public function isEmptyValue(ValueInterface $value): bool
    {
        return !$value instanceof Value || $value->definition === null || $value->definition->isEmpty();
    }

    /** A hash (REST, migration, assistant) and a definition are accepted as the JSON string is. */
    protected function createValueFromInput($inputValue)
    {
        if ($inputValue instanceof FormDefinition) {
            return new Value($inputValue);
        }
        if (is_array($inputValue)) {
            return $this->fromHash($inputValue);
        }

        return parent::createValueFromInput($inputValue);
    }

    /**
     * The shape of the hash that is stored. It is checked on the hash, which is what Ibexa's generic field type is built for
     * (a collection constraint reads an array, not an object).
     */
    protected function getFieldValueConstraints(FieldDefinition $fieldDefinition): Assert\Collection
    {
        $text = static fn (int $max): array => [new Assert\Type('string'), new Assert\Length(max: $max)];
        $id = [new Assert\NotBlank(), new Assert\Type('string'), new Assert\Regex(self::ID_PATTERN, message: 'An id starts with a letter and holds letters, digits, "_" and "-" only (64 characters at most).')];

        return new Assert\Collection(fields: [
            'schema' => [new Assert\Type('int'), new Assert\Range(min: 1, max: FormDefinition::SCHEMA)],
            'steps' => [
                new Assert\Count(min: 1, max: 50),
                new Assert\All([new Assert\Collection(fields: ['id' => $id, 'title' => $text(255)])]),
            ],
            'fields' => [
                new Assert\Count(min: 1, max: 200),
                new Assert\All([new Assert\Collection(fields: [
                    'id' => $id,
                    'kind' => [new Assert\NotBlank(), new Assert\Type('string')],
                    'step' => [new Assert\NotBlank(), new Assert\Type('string')],
                    'label' => [new Assert\NotBlank(), ...$text(255)],
                    'help' => $text(1000),
                    'placeholder' => $text(255),
                    'required' => new Assert\Type('bool'),
                    'options' => new Assert\All([new Assert\Collection(fields: [
                        'value' => [new Assert\NotBlank(), ...$text(255)],
                        'label' => [new Assert\NotBlank(), ...$text(255)],
                    ])]),
                    'settings' => new Assert\Type('array'),
                ])]),
            ],
            'submitLabel' => $text(255),
            'confirmation' => new Assert\Collection(fields: [
                'type' => new Assert\Choice(choices: [Confirmation::MESSAGE, Confirmation::LOCATION]),
                'message' => $text(5000),
                'locationId' => [new Assert\Type('int'), new Assert\Positive()],
            ]),
            'notifications' => new Assert\Collection(fields: [
                'recipients' => [new Assert\Count(max: 20), new Assert\All([new Assert\Email()])],
                'subject' => $text(255),
                'replyToField' => new Assert\Type('string'),
                'copyToSubmitter' => new Assert\Type('bool'),
            ]),
            'store' => new Assert\Type('bool'),
        ]);
    }

    public function validate(FieldDefinition $fieldDefinition, ValueInterface $value): array
    {
        if (!$value instanceof Value || $value->definition === null || $this->isEmptyValue($value)) {
            return [];
        }

        $violations = $this->validator->validate($this->toHash($value), $this->getFieldValueConstraints($fieldDefinition));
        if (count($violations) > 0) {
            return $this->mapConstraintViolationList($violations);
        }

        // What the shape cannot say: the ids that must be unique, the kinds that must exist, the settings that each kind sets.
        return $this->mapConstraintViolationList(new ConstraintViolationList($this->crossChecks($value->definition)));
    }

    /** @return list<ConstraintViolationInterface> */
    private function crossChecks(FormDefinition $definition): array
    {
        $violations = [];

        $steps = [];
        foreach ($definition->steps as $index => $step) {
            if (isset($steps[$step->id])) {
                $violations[] = $this->violation('The step id "%id%" is used twice.', "[steps][$index][id]", ['%id%' => $step->id]);
            }
            $steps[$step->id] = true;
        }

        $ids = [];
        $guards = [];
        foreach ($definition->fields as $index => $field) {
            $path = "[fields][$index]";
            if (isset($ids[$field->id])) {
                $violations[] = $this->violation('The question id "%id%" is used twice.', $path.'[id]', ['%id%' => $field->id]);
            }
            $ids[$field->id] = true;

            if (!isset($steps[$field->step])) {
                $violations[] = $this->violation('The question "%id%" is in the step "%step%", which does not exist.', $path.'[step]', ['%id%' => $field->id, '%step%' => $field->step]);
            }

            if (!$this->kinds->has($field->kind)) {
                $violations[] = $this->violation('The kind of question "%kind%" does not exist.', $path.'[kind]', ['%kind%' => $field->kind]);
                continue;
            }

            $kind = $this->kinds->get($field->kind);
            // a question that guards the form (the anti-spam question) has no use twice
            if ($kind instanceof GuardKind) {
                if (isset($guards[$field->kind])) {
                    $violations[] = $this->violation('The question "%kind%" can be added once only.', $path.'[kind]', ['%kind%' => $field->kind]);
                }
                $guards[$field->kind] = true;
            }
            if (($kind->describe()['options'] ?? false) === true) {
                array_push($violations, ...$this->optionViolations($field->id, $field->options, $path.'[options]'));
            }

            $constraints = $kind->settingsConstraints();
            if ($constraints === null) {
                if ($field->settings !== []) {
                    $violations[] = $this->violation('The kind of question "%kind%" has no settings.', $path.'[settings]', ['%kind%' => $field->kind]);
                }
                continue;
            }
            foreach ($this->validator->validate($field->settings, $constraints) as $violation) {
                $violations[] = new ConstraintViolation(
                    $violation->getMessage(),
                    $violation->getMessageTemplate(),
                    $violation->getParameters(),
                    $violation->getRoot(),
                    $path.'[settings]'.$violation->getPropertyPath(),
                    $violation->getInvalidValue(),
                );
            }
        }

        $replyTo = $definition->notifications->replyToField;
        if ($replyTo !== null && !isset($ids[$replyTo])) {
            $violations[] = $this->violation('The reply-to question "%id%" does not exist.', '[notifications][replyToField]', ['%id%' => $replyTo]);
        }

        if ($definition->confirmation->type === Confirmation::LOCATION && $definition->confirmation->locationId === null) {
            $violations[] = $this->violation('A confirmation that leads to a page needs the page.', '[confirmation][locationId]', []);
        }

        return $violations;
    }

    /**
     * A question with choices needs at least one, and a value that names two of them could not tell them apart in the answers.
     *
     * @param list<array{value: string, label: string}> $options
     *
     * @return list<ConstraintViolation>
     */
    private function optionViolations(string $id, array $options, string $path): array
    {
        if ($options === []) {
            return [$this->violation('The question "%id%" needs at least one choice.', $path, ['%id%' => $id])];
        }

        $violations = [];
        $seen = [];
        foreach ($options as $index => $option) {
            if (isset($seen[$option['value']])) {
                $violations[] = $this->violation('The choice "%value%" of the question "%id%" is used twice.', "$path[$index][value]", ['%value%' => $option['value'], '%id%' => $id]);
            }
            $seen[$option['value']] = true;
        }

        return $violations;
    }

    /** @param array<string, mixed> $parameters */
    private function violation(string $message, string $path, array $parameters): ConstraintViolation
    {
        return new ConstraintViolation(strtr($message, $parameters), $message, $parameters, null, $path, null);
    }
}
