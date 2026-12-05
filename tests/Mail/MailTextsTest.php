<?php

declare(strict_types=1);

namespace Masilia\IbexaFormBuilder\Tests\Mail;

use Masilia\IbexaFormBuilder\Mail\MailTexts;
use Masilia\IbexaFormBuilder\Tests\Support\BuildsMailLook;
use PHPUnit\Framework\TestCase;

final class MailTextsTest extends TestCase
{
    use BuildsMailLook;

    private function texts(): MailTexts
    {
        return new MailTexts($this->localeConverter());
    }

    public function testALanguageOfIbexaIsTheLocaleOfTheTranslatorAndTheCodeOfTheTexts(): void
    {
        self::assertSame('fr_FR', $this->texts()->locale('fre-FR'));
        self::assertSame('fr', $this->texts()->iso('fre-FR'));
        self::assertSame('ar', $this->texts()->iso('ara-MA'));
        self::assertSame('en', $this->texts()->locale('xxx-XX'), 'English when Ibexa does not know the language');
    }

    public function testTheTextsOfTheLanguageOfTheMailComeFirst(): void
    {
        $picked = $this->texts()->pick(['en' => ['copyright' => 'EN', 'tagline' => 'EN tag'], 'fr' => ['copyright' => 'FR']], 'fre-FR', $this->site());

        self::assertSame('FR', $picked['copyright']);
        self::assertSame('EN tag', $picked['tagline'], 'a key that French has not written is taken from the next language');
    }

    public function testTheLanguagesOfTheSiteComeBeforeEnglish(): void
    {
        $site = $this->site(languages: ['ara-MA', 'eng-GB']);

        $picked = $this->texts()->pick(['en' => ['copyright' => 'EN'], 'ar' => ['copyright' => 'AR']], 'fre-FR', $site);

        self::assertSame('AR', $picked['copyright']);
    }

    public function testWhatIsEmptyOrBlankIsNotATextAndWhatIsNotAKeyIsLeftOut(): void
    {
        $picked = $this->texts()->pick(['fr' => ['copyright' => '   ', 'tagline' => ''], 'en' => ['recap_intro' => ' Hello ', 'colour' => 'red']], 'fre-FR');

        self::assertSame(['recap_intro' => 'Hello'], $picked);
    }

    public function testNothingWrittenIsNothing(): void
    {
        self::assertSame([], $this->texts()->pick([], 'eng-GB'));
    }
}
