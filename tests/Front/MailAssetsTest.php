<?php

declare(strict_types=1);

namespace Masilia\IbexaFormBuilder\Tests\Front;

use PHPUnit\Framework\TestCase;

/** The image behind the title of the mails is served by the bundle (`/bundles/masiliaibexaformbuilder/mail/hero-rings.png`): it must be a real PNG, with alpha. */
final class MailAssetsTest extends TestCase
{
    private const PNG = __DIR__.'/../../src/bundle/Resources/public/mail/hero-rings.png';

    public function testTheRingsAreAPngOfTheSizeOfTheMailWithAnAlphaChannel(): void
    {
        $info = getimagesize(self::PNG);

        self::assertIsArray($info);
        self::assertSame(IMAGETYPE_PNG, $info[2]);
        self::assertSame(600, $info[0], 'the width of the card of the mail');
        self::assertSame(240, $info[1]);
        // PNG colour type 6 = truecolour with alpha (byte 25 of the file): the rings sit on any primary colour
        self::assertSame(6, ord((string) file_get_contents(self::PNG, false, null, 25, 1)));
    }

    public function testTheSourceOfTheRingsIsKeptBesideThePng(): void
    {
        self::assertFileExists(dirname(self::PNG).'/hero-rings.svg');
    }
}
