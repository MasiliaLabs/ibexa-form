<?php

declare(strict_types=1);

namespace Masilia\IbexaFormBuilder\Tests\Form;

use Masilia\IbexaFormBuilder\Form\PayloadLimits;
use PHPUnit\Framework\TestCase;

final class PayloadLimitsTest extends TestCase
{
    public function testAFormWithinTheLimitsPasses(): void
    {
        self::assertTrue(PayloadLimits::within(['a' => 'x', 'b' => ['1', '2'], 'c' => ''], 5, 10));
        self::assertTrue(PayloadLimits::within([], 5, 10));
    }

    public function testTooManyValuesAreRefused(): void
    {
        self::assertFalse(PayloadLimits::within(['a' => '1', 'b' => '2', 'c' => '3'], 2, 10));
        self::assertTrue(PayloadLimits::within(['a' => '1', 'b' => '2'], 2, 10));
    }

    public function testAValueThatIsTooLongIsRefusedWhereverItIs(): void
    {
        self::assertFalse(PayloadLimits::within(['a' => str_repeat('x', 11)], 5, 10));
        self::assertFalse(PayloadLimits::within(['a' => ['ok', str_repeat('x', 11)]], 5, 10));
        self::assertTrue(PayloadLimits::within(['a' => str_repeat('x', 10)], 5, 10));
    }

    public function testTheLengthIsInCharactersNotBytes(): void
    {
        self::assertTrue(PayloadLimits::within(['a' => str_repeat('é', 10)], 5, 10));
        self::assertFalse(PayloadLimits::within(['a' => str_repeat('é', 11)], 5, 10));
    }

    public function testNestingThatNoFormMakesIsRefused(): void
    {
        self::assertFalse(PayloadLimits::within(['a' => ['b' => ['c' => ['d' => ['e' => 'x']]]]], 5, 10));
    }
}
