<?php

declare(strict_types=1);

namespace Masilia\IbexaForm\Tests\FieldType;

use Ibexa\Contracts\Core\Repository\Values\ContentType\FieldDefinition;
use Ibexa\Core\FieldType\ValueSerializer\SymfonySerializerAdapter;
use Masilia\Contracts\IbexaForm\Definition\Confirmation;
use Masilia\Contracts\IbexaForm\Definition\FormDefinition;
use Masilia\Contracts\IbexaForm\Definition\FormField;
use Masilia\Contracts\IbexaForm\Definition\Notifications;
use Masilia\Contracts\IbexaForm\Definition\Step;
use Masilia\IbexaForm\FieldKind\AntispamKind;
use Masilia\IbexaForm\FieldKind\TaggedFieldKindRegistry;
use Masilia\IbexaForm\FieldType\Form\Serializer\FormDefinitionNormalizer;
use Masilia\IbexaForm\FieldType\Form\Type;
use Masilia\IbexaForm\FieldType\Form\Value;
use Masilia\IbexaForm\Tests\Support\StubKind;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Serializer\Encoder\JsonEncoder;
use Symfony\Component\Serializer\Serializer;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Validation;

final class FormTypeTest extends TestCase
{
    private Type $type;

    protected function setUp(): void
    {
        $serializer = new Serializer([new FormDefinitionNormalizer()], [new JsonEncoder()]);
        $kinds = new TaggedFieldKindRegistry([
            new StubKind('text', new Assert\Collection(fields: ['maxLength' => new Assert\Range(min: 1, max: 1000)], allowMissingFields: true)),
            new StubKind('email'),
            new StubKind('radio', options: true),
            new AntispamKind(),
        ]);

        $this->type = new Type(
            new SymfonySerializerAdapter($serializer, $serializer, $serializer, $serializer),
            Validation::createValidator(),
            $kinds,
        );
    }

    private function definition(): FormDefinition
    {
        return new FormDefinition(
            [new Step('s1', 'You')],
            [
                new FormField('f_name', 'text', 's1', 'Name', required: true, settings: ['maxLength' => 80]),
                new FormField('f_mail', 'email', 's1', 'E-mail', options: [['value' => 'a', 'label' => 'A']]),
            ],
            'Send',
            new Confirmation(Confirmation::MESSAGE, 'Thank you'),
            new Notifications(['contact@example.org'], 'New message', 'f_mail', true),
            false,
        );
    }

    /** @return list<string> */
    private function messages(FormDefinition $definition): array
    {
        $errors = $this->type->validate($this->createStub(FieldDefinition::class), new Value($definition));

        return array_map(static fn ($error): string => (string) $error->getTranslatableMessage(), $errors);
    }

    public function testTheTypeIsNamedAndNotSearchable(): void
    {
        self::assertSame('masilia_form', $this->type->getFieldTypeIdentifier());
        self::assertFalse($this->type->isSearchable());
        self::assertSame([], $this->type->getSettingsSchema());
    }

    public function testTheHashComesBackAsTheSameDefinition(): void
    {
        $value = new Value($this->definition());

        $hash = $this->type->toHash($value);

        self::assertIsArray($hash);
        self::assertSame(1, $hash['schema']);
        self::assertEquals($value, $this->type->fromHash($hash));
    }

    public function testNoFormIsStoredAsNothing(): void
    {
        self::assertNull($this->type->toHash(new Value()));
        self::assertNull($this->type->toHash(new Value(new FormDefinition())));
        self::assertEquals(new Value(), $this->type->fromHash(null));
        self::assertTrue($this->type->isEmptyValue(new Value(new FormDefinition([new Step('s1')]))));
    }

    public function testAHashFromTheOutsideIsReadWithoutAnException(): void
    {
        $value = $this->type->fromHash([
            'fields' => [['id' => 'a', 'kind' => 'text', 'step' => 's1', 'label' => 'A', 'options' => ['x', ['label' => 'Y']], 'unknown' => 1], 'not a row'],
            'steps' => 'broken',
            'notifications' => ['recipients' => ['', 'a@b.c', 12]],
        ]);

        $definition = $value->definition;
        self::assertInstanceOf(FormDefinition::class, $definition);
        self::assertCount(1, $definition->fields);
        self::assertSame([], $definition->steps);
        self::assertSame([['value' => 'x', 'label' => 'x'], ['value' => 'Y', 'label' => 'Y']], $definition->fields[0]->options);
        self::assertSame(['a@b.c', '12'], $definition->notifications->recipients);
        self::assertTrue($definition->store);
    }

    public function testTheValueIsAcceptedFromADefinitionAHashAndAJsonString(): void
    {
        $definition = $this->definition();
        $hash = $this->type->toHash(new Value($definition));

        self::assertEquals(new Value($definition), $this->type->acceptValue($definition));
        self::assertEquals(new Value($definition), $this->type->acceptValue($hash));
        self::assertEquals(new Value($definition), $this->type->acceptValue(json_encode($hash, JSON_THROW_ON_ERROR)));
        self::assertEquals(new Value(), $this->type->acceptValue(null));
    }

    public function testAValidFormHasNoError(): void
    {
        self::assertSame([], $this->messages($this->definition()));
    }

    public function testAnEmptyValueHasNoError(): void
    {
        self::assertSame([], $this->type->validate($this->createStub(FieldDefinition::class), new Value()));
    }

    public function testTheShapeIsChecked(): void
    {
        $definition = new FormDefinition([new Step('1bad id')], [new FormField('f', 'text', '1bad id', '')]);

        $messages = implode("\n", $this->messages($definition));

        self::assertStringContainsString('An id starts with a letter', $messages);
        self::assertStringContainsString('This value should not be blank', $messages);
    }

    public function testIdsAreUnique(): void
    {
        $definition = new FormDefinition(
            [new Step('s1'), new Step('s1')],
            [new FormField('a', 'text', 's1', 'A'), new FormField('a', 'text', 's1', 'B')],
        );

        $messages = $this->messages($definition);

        self::assertContains('The step id "s1" is used twice.', $messages);
        self::assertContains('The question id "a" is used twice.', $messages);
    }

    public function testTheAntispamQuestionCanBeAddedOnceOnly(): void
    {
        $once = new FormDefinition([new Step('s1')], [new FormField('a', 'text', 's1', 'A'), new FormField('r1', 'antispam', 's1', 'Anti-spam', settings: ['invisible' => true])]);
        $twice = new FormDefinition([new Step('s1')], [new FormField('r1', 'antispam', 's1', 'Anti-spam'), new FormField('a', 'text', 's1', 'A'), new FormField('r2', 'antispam', 's1', 'Anti-spam')]);

        self::assertSame([], $this->messages($once));
        self::assertSame(['The question "antispam" can be added once only.'], $this->messages($twice));
    }

    public function testAQuestionIsInAStepThatExistsAndHasAKindThatExists(): void
    {
        $definition = new FormDefinition([new Step('s1')], [new FormField('a', 'nope', 's9', 'A')]);

        $messages = $this->messages($definition);

        self::assertContains('The question "a" is in the step "s9", which does not exist.', $messages);
        self::assertContains('The kind of question "nope" does not exist.', $messages);
    }

    public function testTheSettingsAreCheckedByTheKind(): void
    {
        $tooLong = new FormDefinition([new Step('s1')], [new FormField('a', 'text', 's1', 'A', settings: ['maxLength' => 5000])]);
        $notAllowed = new FormDefinition([new Step('s1')], [new FormField('a', 'email', 's1', 'A', settings: ['maxLength' => 5])]);

        self::assertNotSame([], $this->messages($tooLong));
        self::assertContains('The kind of question "email" has no settings.', $this->messages($notAllowed));
    }

    public function testAQuestionWithChoicesNeedsChoicesThatDiffer(): void
    {
        $none = new FormDefinition([new Step('s1')], [new FormField('a', 'radio', 's1', 'A')]);
        $twice = new FormDefinition([new Step('s1')], [new FormField('a', 'radio', 's1', 'A', options: [['value' => 'x', 'label' => 'X'], ['value' => 'x', 'label' => 'Again']])]);
        $fine = new FormDefinition([new Step('s1')], [new FormField('a', 'radio', 's1', 'A', options: [['value' => 'x', 'label' => 'X'], ['value' => 'y', 'label' => 'X']])]);

        self::assertContains('The question "a" needs at least one choice.', $this->messages($none));
        self::assertContains('The choice "x" of the question "a" is used twice.', $this->messages($twice));
        self::assertSame([], $this->messages($fine));
    }

    public function testTheReplyToQuestionAndTheConfirmationPageMustExist(): void
    {
        $definition = new FormDefinition(
            [new Step('s1')],
            [new FormField('a', 'text', 's1', 'A')],
            confirmation: new Confirmation(Confirmation::LOCATION),
            notifications: new Notifications(replyToField: 'ghost'),
        );

        $messages = $this->messages($definition);

        self::assertContains('The reply-to question "ghost" does not exist.', $messages);
        self::assertContains('A confirmation that leads to a page needs the page.', $messages);
    }

    public function testTheRecipientsAreAddresses(): void
    {
        $definition = new FormDefinition([new Step('s1')], [new FormField('a', 'text', 's1', 'A')], notifications: new Notifications(['not-an-address']));

        self::assertStringContainsString('valid email', implode("\n", $this->messages($definition)));
    }

    public function testTheValueIsNamedByItsFirstStepOrItsButton(): void
    {
        self::assertSame('You', (string) new Value($this->definition()));
        self::assertSame('Send', (string) new Value(new FormDefinition(submitLabel: 'Send')));
        self::assertSame('', (string) new Value());
    }
}
