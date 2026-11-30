<?php

declare(strict_types=1);

namespace Masilia\IbexaFormBuilder\FieldType\Form\Serializer;

use Masilia\Contracts\IbexaFormBuilder\Definition\Confirmation;
use Masilia\Contracts\IbexaFormBuilder\Definition\FormDefinition;
use Masilia\Contracts\IbexaFormBuilder\Definition\FormField;
use Masilia\Contracts\IbexaFormBuilder\Definition\Notifications;
use Masilia\Contracts\IbexaFormBuilder\Definition\Step;
use Masilia\IbexaFormBuilder\FieldType\Form\Value;
use Symfony\Component\Serializer\Normalizer\DenormalizerInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

/**
 * The value of the field as the hash that is stored (JSON in the content), and back.
 *
 * Reading is lenient: what is missing takes its default, what has the wrong type is brought to the right one, what is unknown is
 * dropped. The rules of a definition are the business of the field type's validation, which reports them to the editor; a hash that
 * comes from the REST API, a migration or the assistant must not end in an exception here.
 *
 * @internal
 */
final class FormDefinitionNormalizer implements NormalizerInterface, DenormalizerInterface
{
    /** @return array<string, mixed> */
    public function normalize(mixed $data, ?string $format = null, array $context = []): array
    {
        $definition = $data instanceof Value ? ($data->definition ?? new FormDefinition()) : new FormDefinition();

        return [
            'schema' => $definition->schema,
            'steps' => array_map(static fn (Step $step): array => ['id' => $step->id, 'title' => $step->title], $definition->steps),
            'fields' => array_map(static fn (FormField $field): array => [
                'id' => $field->id,
                'kind' => $field->kind,
                'step' => $field->step,
                'label' => $field->label,
                'help' => $field->help,
                'placeholder' => $field->placeholder,
                'required' => $field->required,
                'options' => $field->options,
                'settings' => $field->settings,
            ], $definition->fields),
            'submitLabel' => $definition->submitLabel,
            'confirmation' => [
                'type' => $definition->confirmation->type,
                'message' => $definition->confirmation->message,
                'locationId' => $definition->confirmation->locationId,
            ],
            'notifications' => [
                'recipients' => $definition->notifications->recipients,
                'subject' => $definition->notifications->subject,
                'replyToField' => $definition->notifications->replyToField,
                'copyToSubmitter' => $definition->notifications->copyToSubmitter,
            ],
            'store' => $definition->store,
        ];
    }

    public function denormalize(mixed $data, string $type, ?string $format = null, array $context = []): mixed
    {
        $hash = self::map($data);
        $confirmation = self::map($hash['confirmation'] ?? null);
        $notifications = self::map($hash['notifications'] ?? null);

        $schema = $hash['schema'] ?? null;
        $confirmationType = self::string($confirmation['type'] ?? null) === Confirmation::LOCATION ? Confirmation::LOCATION : Confirmation::MESSAGE;
        $replyTo = self::string($notifications['replyToField'] ?? null);

        return new Value(new FormDefinition(
            steps: array_map(
                static fn (array $step): Step => new Step(self::string($step['id'] ?? null), self::string($step['title'] ?? null)),
                self::rows($hash['steps'] ?? null),
            ),
            fields: array_map(static fn (array $field): FormField => new FormField(
                id: self::string($field['id'] ?? null),
                kind: self::string($field['kind'] ?? null),
                step: self::string($field['step'] ?? null),
                label: self::string($field['label'] ?? null),
                help: self::string($field['help'] ?? null),
                placeholder: self::string($field['placeholder'] ?? null),
                required: (bool) ($field['required'] ?? false),
                options: self::options($field['options'] ?? null),
                settings: self::map($field['settings'] ?? null),
            ), self::rows($hash['fields'] ?? null)),
            submitLabel: self::string($hash['submitLabel'] ?? null),
            confirmation: new Confirmation(
                $confirmationType,
                self::string($confirmation['message'] ?? null),
                is_numeric($confirmation['locationId'] ?? null) ? (int) $confirmation['locationId'] : null,
            ),
            notifications: new Notifications(
                array_values(array_filter(
                    array_map(self::string(...), is_array($notifications['recipients'] ?? null) ? $notifications['recipients'] : []),
                    static fn (string $address): bool => $address !== '',
                )),
                self::string($notifications['subject'] ?? null),
                $replyTo === '' ? null : $replyTo,
                (bool) ($notifications['copyToSubmitter'] ?? false),
            ),
            store: (bool) ($hash['store'] ?? true),
            schema: is_numeric($schema) ? (int) $schema : FormDefinition::SCHEMA,
        ));
    }

    public function supportsNormalization(mixed $data, ?string $format = null, array $context = []): bool
    {
        return $data instanceof Value;
    }

    public function supportsDenormalization(mixed $data, string $type, ?string $format = null, array $context = []): bool
    {
        return $type === Value::class;
    }

    /** @return array<class-string, bool> */
    public function getSupportedTypes(?string $format): array
    {
        return [Value::class => true];
    }

    private static function string(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }

    /** @return array<string, mixed> */
    private static function map(mixed $value): array
    {
        return is_array($value) ? $value : [];
    }

    /** @return list<array<string, mixed>> */
    private static function rows(mixed $value): array
    {
        return is_array($value) ? array_values(array_filter($value, is_array(...))) : [];
    }

    /**
     * A choice is `{value, label}`; a plain string stands for both.
     *
     * @return list<array{value: string, label: string}>
     */
    private static function options(mixed $value): array
    {
        $options = [];
        foreach (is_array($value) ? $value : [] as $option) {
            if (is_array($option)) {
                $label = self::string($option['label'] ?? null);
                $choice = self::string($option['value'] ?? null);
                $options[] = ['value' => $choice !== '' ? $choice : $label, 'label' => $label !== '' ? $label : $choice];
            } elseif (is_scalar($option)) {
                $options[] = ['value' => (string) $option, 'label' => (string) $option];
            }
        }

        return $options;
    }
}
