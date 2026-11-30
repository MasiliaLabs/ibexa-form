<?php

declare(strict_types=1);

namespace Masilia\IbexaFormBuilder\Capability;

use Masilia\Contracts\IbexaAi\Os\AbstractCapability;
use Masilia\Contracts\IbexaAi\Os\CapabilityResult;
use Masilia\Contracts\IbexaAi\Os\Risk;
use Masilia\Contracts\IbexaFormBuilder\Definition\FormDefinition;
use Masilia\Contracts\IbexaFormBuilder\FieldKind\FieldKindRegistry;
use stdClass;

/**
 * What it takes to write a form: the kinds of question, and the shape of the value of a field `masilia_form`. With it the assistant can
 * write the value for `content.create` or `content.update`, which is how a form is made.
 *
 * @internal
 */
final class FormKindsListCapability extends AbstractCapability
{
    public function __construct(private readonly FieldKindRegistry $kinds)
    {
    }

    public function name(): string
    {
        return 'form.kinds.list';
    }

    public function summary(): string
    {
        return 'The kinds of question a form can have, and the shape of the value of a form field.';
    }

    public function description(): string
    {
        return 'Gives the kinds of question (text, e-mail, choices, file...) with the settings each accepts and whether it takes choices, and the shape of the value of a field of the type masilia_form. Use it before writing or changing a form: the value is given to content.create or content.update as the value of that field.';
    }

    public function inputSchema(): array
    {
        return ['type' => 'object', 'properties' => new stdClass()];
    }

    public function risk(): Risk
    {
        return Risk::READ;
    }

    public function examples(): array
    {
        return [['description' => 'What can be put in a form', 'arguments' => []]];
    }

    public function execute(array $arguments): CapabilityResult
    {
        $kinds = [];
        foreach ($this->kinds->all() as $identifier => $kind) {
            $description = $kind->describe();
            $kinds[] = [
                'id' => $identifier,
                'answered_by_the_visitor' => $description['input'] ?? true,
                'has_choices' => $description['options'] ?? false,
                'settings' => $description['settings'] ?? [],
            ];
        }

        return CapabilityResult::ok(sprintf('%d kinds of question.', count($kinds)), ['kinds' => $kinds, 'value' => self::shape()]);
    }

    /**
     * The value of a field `masilia_form`, explained by an example. A question has an id that does not change once the form is
     * published (the answers are kept under it): a letter first, then letters, digits, `_` or `-`.
     *
     * @return array<string, mixed>
     */
    public static function shape(): array
    {
        return [
            'schema' => FormDefinition::SCHEMA,
            'steps' => [['id' => 's1', 'title' => 'About you']],
            'fields' => [
                ['id' => 'q_name', 'kind' => 'text', 'step' => 's1', 'label' => 'Your name', 'help' => '', 'placeholder' => '', 'required' => true, 'options' => [], 'settings' => ['maxLength' => 80]],
                ['id' => 'q_mail', 'kind' => 'email', 'step' => 's1', 'label' => 'Your e-mail', 'help' => '', 'placeholder' => '', 'required' => true, 'options' => [], 'settings' => []],
                ['id' => 'q_topic', 'kind' => 'select', 'step' => 's1', 'label' => 'Topic', 'help' => '', 'placeholder' => '', 'required' => false, 'options' => [['value' => 'press', 'label' => 'Press'], ['value' => 'other', 'label' => 'Other']], 'settings' => []],
            ],
            'submitLabel' => 'Send',
            'confirmation' => ['type' => 'message', 'message' => 'Thank you, we will answer soon.', 'locationId' => null],
            'notifications' => ['recipients' => ['contact@example.org'], 'subject' => 'New message', 'replyToField' => 'q_mail', 'copyToSubmitter' => false],
            'store' => true,
        ];
    }
}
