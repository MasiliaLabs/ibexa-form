<?php

declare(strict_types=1);

namespace Masilia\IbexaFormBuilder\Tests\FieldType;

use InvalidArgumentException;
use LogicException;
use Masilia\IbexaFormBuilder\FieldKind\TaggedFieldKindRegistry;
use Masilia\IbexaFormBuilder\Tests\Support\StubKind;
use PHPUnit\Framework\TestCase;

final class FieldKindRegistryTest extends TestCase
{
    public function testAKindIsFoundByItsName(): void
    {
        $registry = new TaggedFieldKindRegistry([new StubKind('text'), new StubKind('email')]);

        self::assertTrue($registry->has('email'));
        self::assertFalse($registry->has('nope'));
        self::assertSame('text', $registry->get('text')->identifier());
        self::assertSame(['text', 'email'], array_keys($registry->all()));
    }

    public function testAnUnknownKindIsReportedWithTheKnownOnes(): void
    {
        $registry = new TaggedFieldKindRegistry([new StubKind('text')]);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('known: text');

        $registry->get('nope');
    }

    public function testTwoKindsCannotShareAName(): void
    {
        $this->expectException(LogicException::class);

        new TaggedFieldKindRegistry([new StubKind('text'), new StubKind('text')]);
    }
}
