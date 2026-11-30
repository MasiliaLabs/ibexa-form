<?php

declare(strict_types=1);

namespace Masilia\IbexaFormBuilder\Tests\FieldKind;

use Masilia\Contracts\IbexaFormBuilder\FieldKind\FieldKind;
use Masilia\IbexaFormBuilder\FieldKind\CheckboxesKind;
use Masilia\IbexaFormBuilder\FieldKind\CheckboxKind;
use Masilia\IbexaFormBuilder\FieldKind\DateKind;
use Masilia\IbexaFormBuilder\FieldKind\EmailKind;
use Masilia\IbexaFormBuilder\FieldKind\FileKind;
use Masilia\IbexaFormBuilder\FieldKind\HiddenKind;
use Masilia\IbexaFormBuilder\FieldKind\NumberKind;
use Masilia\IbexaFormBuilder\FieldKind\ParagraphKind;
use Masilia\IbexaFormBuilder\FieldKind\RadioKind;
use Masilia\IbexaFormBuilder\FieldKind\SelectKind;
use Masilia\IbexaFormBuilder\FieldKind\TaggedFieldKindRegistry;
use Masilia\IbexaFormBuilder\FieldKind\TelKind;
use Masilia\IbexaFormBuilder\FieldKind\TextareaKind;
use Masilia\IbexaFormBuilder\FieldKind\TextKind;
use Masilia\IbexaFormBuilder\FieldKind\UrlKind;
use Masilia\IbexaFormBuilder\Tests\Support\ArrayConfigResolver;
use Masilia\IbexaFormBuilder\Tests\Support\StubKind;
use PHPUnit\Framework\TestCase;

final class KindsCatalogTest extends TestCase
{
    /** @return list<FieldKind> */
    private function kinds(): array
    {
        // given in no particular order: the palette is ordered by what the kinds say
        return [
            new ParagraphKind(), new FileKind(ArrayConfigResolver::settings()), new HiddenKind(), new CheckboxKind(), new CheckboxesKind(), new RadioKind(), new SelectKind(),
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

    public function testThePaletteHasTheFourteenKindsInTheirOrder(): void
    {
        $registry = new TaggedFieldKindRegistry($this->kinds());

        self::assertSame(
            ['text', 'textarea', 'email', 'tel', 'url', 'number', 'date', 'select', 'radio', 'checkboxes', 'checkbox', 'file', 'hidden', 'paragraph'],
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
