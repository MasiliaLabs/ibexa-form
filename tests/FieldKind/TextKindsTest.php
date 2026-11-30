<?php

declare(strict_types=1);

namespace Masilia\IbexaFormBuilder\Tests\FieldKind;

use Masilia\Contracts\IbexaFormBuilder\Definition\FormField;
use Masilia\IbexaFormBuilder\FieldKind\DateKind;
use Masilia\IbexaFormBuilder\FieldKind\EmailKind;
use Masilia\IbexaFormBuilder\FieldKind\NumberKind;
use Masilia\IbexaFormBuilder\FieldKind\TelKind;
use Masilia\IbexaFormBuilder\FieldKind\TextareaKind;
use Masilia\IbexaFormBuilder\FieldKind\TextKind;
use Masilia\IbexaFormBuilder\FieldKind\UrlKind;

final class TextKindsTest extends KindTestCase
{
    public function testATextIsKeptTrimmedAndEmptyIsNothing(): void
    {
        $kind = new TextKind();
        $field = new FormField('f', 'text', 's', 'Name');

        $form = $this->submit($kind, $field, '  Ada  ');
        self::assertTrue($form->isValid());
        self::assertSame('Ada', $kind->toAnswer($form->get('f')->getData(), $field)->value);

        self::assertNull($kind->toAnswer($this->submit($kind, $field, '   ')->get('f')->getData(), $field)->value);
    }

    public function testATextHasALengthAndIsRequiredWhenAskedTo(): void
    {
        $kind = new TextKind();

        self::assertFalse($this->submit($kind, new FormField('f', 'text', 's', 'N', settings: ['maxLength' => 3]), 'Ada!')->isValid());
        self::assertFalse($this->submit($kind, new FormField('f', 'text', 's', 'N', settings: ['minLength' => 3]), 'Ad')->isValid());
        self::assertFalse($this->submit($kind, new FormField('f', 'text', 's', 'N', required: true), '')->isValid());
        self::assertTrue($this->submit($kind, new FormField('f', 'text', 's', 'N'), '')->isValid());
        // by default a text is a line of 255 characters at most
        self::assertFalse($this->submit($kind, new FormField('f', 'text', 's', 'N'), str_repeat('a', 256))->isValid());
    }

    public function testTheSettingsOfATextAreChecked(): void
    {
        $kind = new TextKind();

        self::assertSame(0, $this->settingsErrors($kind, ['minLength' => 2, 'maxLength' => 10]));
        self::assertSame(0, $this->settingsErrors($kind, []));
        self::assertGreaterThan(0, $this->settingsErrors($kind, ['maxLength' => 5000]));
        self::assertGreaterThan(0, $this->settingsErrors($kind, ['minLength' => 10, 'maxLength' => 2]));
        self::assertGreaterThan(0, $this->settingsErrors($kind, ['unknown' => 1]));
    }

    public function testATextareaIsLongerThanAText(): void
    {
        $kind = new TextareaKind();
        $field = new FormField('f', 'textarea', 's', 'Message');

        self::assertTrue($this->submit($kind, $field, str_repeat('a', 5000))->isValid());
        self::assertFalse($this->submit($kind, $field, str_repeat('a', 5001))->isValid());
        self::assertSame(0, $this->settingsErrors($kind, ['rows' => 8, 'maxLength' => 9000]));
        self::assertGreaterThan(0, $this->settingsErrors($kind, ['rows' => 1]));
    }

    public function testAnEmailIsAnAddress(): void
    {
        $kind = new EmailKind();
        $field = new FormField('f', 'email', 's', 'E-mail');

        $form = $this->submit($kind, $field, 'ada@example.org');
        self::assertTrue($form->isValid());
        self::assertSame('ada@example.org', $kind->toAnswer($form->get('f')->getData(), $field)->value);
        self::assertFalse($this->submit($kind, $field, 'not-an-address')->isValid());
    }

    public function testATelIsAPhoneNumber(): void
    {
        $kind = new TelKind();
        $field = new FormField('f', 'tel', 's', 'Phone');

        self::assertTrue($this->submit($kind, $field, '+33 1 23 45 67 89')->isValid());
        self::assertTrue($this->submit($kind, $field, '01.23.45.67.89')->isValid());
        self::assertFalse($this->submit($kind, $field, 'call me')->isValid());
    }

    public function testAnUrlIsHttpAndGetsHttpsWithoutAScheme(): void
    {
        $kind = new UrlKind();
        $field = new FormField('f', 'url', 's', 'Site');

        $form = $this->submit($kind, $field, 'example.org/page');
        self::assertTrue($form->isValid());
        self::assertSame('https://example.org/page', $form->get('f')->getData());
        self::assertFalse($this->submit($kind, $field, 'ftp://example.org')->isValid());
    }

    public function testANumberIsBetweenItsBoundsAndWholeNumbersAreKeptWhole(): void
    {
        $kind = new NumberKind();
        $field = new FormField('f', 'number', 's', 'Age', settings: ['min' => 18, 'max' => 99]);

        $form = $this->submit($kind, $field, '42');
        self::assertTrue($form->isValid());
        self::assertSame(42, $kind->toAnswer($form->get('f')->getData(), $field)->value);
        self::assertFalse($this->submit($kind, $field, '17')->isValid());
        self::assertFalse($this->submit($kind, $field, '100')->isValid());

        $decimal = $this->submit($kind, new FormField('f', 'number', 's', 'Size'), '1.5');
        self::assertSame(1.5, $kind->toAnswer($decimal->get('f')->getData(), $field)->value);
    }

    public function testANumberCanBeAskedToBeWhole(): void
    {
        $kind = new NumberKind();
        $field = new FormField('f', 'number', 's', 'Count', settings: ['integer' => true]);

        self::assertTrue($this->submit($kind, $field, '3')->isValid());
        self::assertFalse($this->submit($kind, $field, '3.5')->isValid());
        self::assertGreaterThan(0, $this->settingsErrors($kind, ['min' => 10, 'max' => 2]));
        self::assertSame(0, $this->settingsErrors($kind, ['min' => 1.5, 'max' => 2, 'integer' => false]));
    }

    public function testADateIsADayBetweenItsBounds(): void
    {
        $kind = new DateKind();
        $field = new FormField('f', 'date', 's', 'Day', settings: ['min' => '2026-01-01', 'max' => '2026-12-31']);

        $form = $this->submit($kind, $field, '2026-06-15');
        self::assertTrue($form->isValid());
        self::assertSame('2026-06-15', $kind->toAnswer($form->get('f')->getData(), $field)->value);
        self::assertFalse($this->submit($kind, $field, '2025-12-31')->isValid());
        self::assertFalse($this->submit($kind, $field, '2027-01-01')->isValid());
        self::assertGreaterThan(0, $this->settingsErrors($kind, ['min' => 'tomorrow']));
        self::assertGreaterThan(0, $this->settingsErrors($kind, ['min' => '2026-05-01', 'max' => '2026-01-01']));
    }
}
