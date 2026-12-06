<?php

declare(strict_types=1);

namespace Masilia\IbexaForm\Tests\FieldKind;

use Masilia\Contracts\IbexaForm\FieldKind\FieldKind;
use Masilia\IbexaForm\FieldKind\AntispamKind;
use Masilia\IbexaForm\FieldKind\CheckboxesKind;
use Masilia\IbexaForm\FieldKind\CheckboxKind;
use Masilia\IbexaForm\FieldKind\DateKind;
use Masilia\IbexaForm\FieldKind\EmailKind;
use Masilia\IbexaForm\FieldKind\FileKind;
use Masilia\IbexaForm\FieldKind\HiddenKind;
use Masilia\IbexaForm\FieldKind\NumberKind;
use Masilia\IbexaForm\FieldKind\ParagraphKind;
use Masilia\IbexaForm\FieldKind\RadioKind;
use Masilia\IbexaForm\FieldKind\SelectKind;
use Masilia\IbexaForm\FieldKind\TaggedFieldKindRegistry;
use Masilia\IbexaForm\FieldKind\TelKind;
use Masilia\IbexaForm\FieldKind\TextareaKind;
use Masilia\IbexaForm\FieldKind\TextKind;
use Masilia\IbexaForm\FieldKind\UrlKind;
use Masilia\IbexaForm\Tests\Support\ArrayConfigResolver;
use Masilia\IbexaForm\Tests\Support\StubKind;
use PHPUnit\Framework\TestCase;

final class KindsCatalogTest extends TestCase
{
    /** @return list<FieldKind> */
    private function kinds(): array
    {
        // given in no particular order: the palette is ordered by what the kinds say
        return [
            new AntispamKind(), new ParagraphKind(), new FileKind(ArrayConfigResolver::settings()), new HiddenKind(), new CheckboxKind(), new CheckboxesKind(), new RadioKind(), new SelectKind(),
            new DateKind(), new NumberKind(), new UrlKind(), new TelKind(), new EmailKind(), new TextareaKind(), new TextKind(),
        ];
    }

    public function testEveryKindIsDescribedForTheBuilder(): void
    {
        foreach ($this->kinds() as $kind) {
            $description = $kind->describe();

            self::assertSame('kind.'.$kind->identifier().'.label', $description['label']);
            self::assertIsString($description['icon']);
            self::assertIsInt($description['position']);
            self::assertSame($kind->isInput(), $description['input']);
            self::assertIsBool($description['options']);
            foreach ($description['settings'] as $setting) {
                self::assertSame(['name', 'type', 'default', 'min', 'max'], array_keys($setting), $kind->identifier());
                // what the builder offers is what the kind accepts
                self::assertNotNull($kind->settingsConstraints(), $kind->identifier());
                self::assertArrayHasKey($setting['name'], $kind->settingsConstraints()->fields, $kind->identifier());
            }
        }
    }

    public function testThePaletteHasTheFifteenKindsInTheirOrder(): void
    {
        $registry = new TaggedFieldKindRegistry($this->kinds());

        self::assertSame(
            ['text', 'textarea', 'email', 'tel', 'url', 'number', 'date', 'select', 'radio', 'checkboxes', 'checkbox', 'file', 'hidden', 'paragraph', 'antispam'],
            array_keys($registry->all()),
        );
    }

    public function testTheKindsOfAProjectComeAfterThoseOfThePackage(): void
    {
        $registry = new TaggedFieldKindRegistry([new StubKind('mine'), new TextKind(), new EmailKind()]);

        self::assertSame(['text', 'email', 'mine'], array_keys($registry->all()));
    }

    public function testOnlyTheKindsWithChoicesTakeOptions(): void
    {
        $withOptions = array_map(
            static fn (FieldKind $kind): string => $kind->identifier(),
            array_filter($this->kinds(), static fn (FieldKind $kind): bool => $kind->describe()['options']),
        );

        sort($withOptions);
        self::assertSame(['checkboxes', 'radio', 'select'], $withOptions);
    }
}
