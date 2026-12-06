<?php

declare(strict_types=1);

namespace Masilia\IbexaForm\Tests\FieldKind;

use Masilia\Contracts\IbexaForm\Definition\FormField;
use Masilia\IbexaForm\FieldKind\CheckboxesKind;
use Masilia\IbexaForm\FieldKind\CheckboxKind;
use Masilia\IbexaForm\FieldKind\RadioKind;
use Masilia\IbexaForm\FieldKind\SelectKind;

final class ChoiceKindsTest extends KindTestCase
{
    /** @return list<array{value: string, label: string}> */
    private function options(): array
    {
        return [['value' => 'fr', 'label' => 'France'], ['value' => 'ma', 'label' => 'Maroc'], ['value' => '3', 'label' => 'Three']];
    }

    public function testASelectKeepsTheLabelTheVisitorRead(): void
    {
        $kind = new SelectKind();
        $field = new FormField('f', 'select', 's', 'Country', options: $this->options());

        $form = $this->submit($kind, $field, 'ma');
        self::assertTrue($form->isValid());
        self::assertSame('Maroc', $kind->toAnswer($form->get('f')->getData(), $field)->value, 'the label, not the value of the choice');
        self::assertSame('Three', $kind->toAnswer($this->submit($kind, $field, '3')->get('f')->getData(), $field)->value);
        self::assertFalse($this->submit($kind, $field, 'xx')->isValid());
        self::assertTrue($kind->describe()['options']);
    }

    public function testARadioIsRequiredWhenAskedTo(): void
    {
        $kind = new RadioKind();

        self::assertFalse($this->submit($kind, new FormField('f', 'radio', 's', 'C', required: true, options: $this->options()), '')->isValid());
        self::assertTrue($this->submit($kind, new FormField('f', 'radio', 's', 'C', options: $this->options()), '')->isValid());
        self::assertFalse($this->submit($kind, new FormField('f', 'radio', 's', 'C', options: $this->options()), 'xx')->isValid());
    }

    public function testCheckboxesKeepAListOfLabelsBetweenTheirBounds(): void
    {
        $kind = new CheckboxesKind();
        $field = new FormField('f', 'checkboxes', 's', 'Countries', options: $this->options(), settings: ['min' => 1, 'max' => 2]);

        $form = $this->submit($kind, $field, ['fr', 'ma']);
        self::assertTrue($form->isValid());
        self::assertSame(['France', 'Maroc'], $kind->toAnswer($form->get('f')->getData(), $field)->value);
        self::assertFalse($this->submit($kind, $field, ['fr', 'ma', '3'])->isValid());
        self::assertFalse($this->submit($kind, $field, [])->isValid());
        self::assertFalse($this->submit($kind, $field, ['xx'])->isValid());
        self::assertNull($kind->toAnswer([], $field)->value);
        self::assertGreaterThan(0, $this->settingsErrors($kind, ['min' => 3, 'max' => 1]));
    }

    public function testACheckboxIsABooleanAndMustBeCheckedWhenRequired(): void
    {
        $kind = new CheckboxKind();
        $required = new FormField('f', 'checkbox', 's', 'I accept', required: true);
        $optional = new FormField('f', 'checkbox', 's', 'Newsletter');

        $form = $this->submit($kind, $required, '1');
        self::assertTrue($form->isValid());
        self::assertTrue($kind->toAnswer($form->get('f')->getData(), $required)->value);

        $unchecked = $form->getName() === '' ? $form : $this->submit($kind, $required, null);
        self::assertFalse($unchecked->isValid());
        self::assertSame(['This box must be checked.'], $this->errors($unchecked));

        $form = $this->submit($kind, $optional, null);
        self::assertTrue($form->isValid());
        self::assertFalse($kind->toAnswer($form->get('f')->getData(), $optional)->value);
    }

    public function testAnAnswerKeepsTheLabelOfThatTimeWhateverTheEditorChangesLater(): void
    {
        $kind = new RadioKind();
        $field = new FormField('f', 'radio', 's', 'Topic', options: [['value' => 'c_k3x9', 'label' => 'Press']]);
        $answer = $kind->toAnswer($this->submit($kind, $field, 'c_k3x9')->get('f')->getData(), $field);

        // the choice is corrected afterwards: the answer already kept says what the visitor read
        $corrected = new FormField('f', 'radio', 's', 'Topic', options: [['value' => 'c_k3x9', 'label' => 'Media']]);

        self::assertSame('Press', $answer->value);
        self::assertSame('Media', $kind->toAnswer('c_k3x9', $corrected)->value);
    }

    public function testAnArabicLabelNeedsNoValueMadeFromIt(): void
    {
        $kind = new SelectKind();
        $field = new FormField('f', 'select', 's', 'اللغة', options: [['value' => 'c_ab12', 'label' => 'العربية']]);

        self::assertSame('العربية', $kind->toAnswer($this->submit($kind, $field, 'c_ab12')->get('f')->getData(), $field)->value);
    }
}
