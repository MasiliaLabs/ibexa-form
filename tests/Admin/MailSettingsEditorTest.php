<?php

declare(strict_types=1);

namespace Masilia\IbexaFormBuilder\Tests\Admin;

use Masilia\IbexaFormBuilder\Admin\InvalidMailSettings;
use Masilia\IbexaFormBuilder\Admin\MailSettingsEditor;
use Masilia\IbexaFormBuilder\Settings\FormBuilderSettings;
use Masilia\IbexaFormBuilder\Settings\MailSettings;
use Masilia\IbexaFormBuilder\Tests\Support\BuildsMailAdmin;
use Masilia\IbexaFormBuilder\Tests\Support\InMemoryMailSettingsStore;
use PHPUnit\Framework\TestCase;

final class MailSettingsEditorTest extends TestCase
{
    use BuildsMailAdmin;

    private InMemoryMailSettingsStore $store;

    protected function setUp(): void
    {
        $this->store = new InMemoryMailSettingsStore();
    }

    private function editor(): MailSettingsEditor
    {
        return $this->mailEditor($this->store, ['mail.tokens.primary' => '#065f46']);
    }

    /** @param list<array{path: string, message: string}> $expected the paths of the problems */
    private function assertProblems(array $body, array $expected): void
    {
        try {
            $this->editor()->parse($this->site(), $body);
            self::fail('the settings are refused');
        } catch (InvalidMailSettings $e) {
            self::assertSame($expected, array_column($e->problems, 'path'));
        }
    }

    public function testASiteThatSetNothingHasADocumentWithItsConfigAsABase(): void
    {
        $document = $this->editor()->document($this->site());

        self::assertFalse($document['saved']);
        self::assertSame('example_group', $document['site']['identifier']);
        self::assertSame('#065f46', $document['base']['primary'], 'what the mails are without the admin: the config');
        self::assertSame(FormBuilderSettings::MAIL_TOKENS['text'], $document['base']['text']);
        self::assertSame([], $document['tokens']);
        self::assertSame([['code' => 'en', 'ibexa' => 'eng-GB'], ['code' => 'fr', 'ibexa' => 'fre-FR']], $document['languages']);
        self::assertSame('https://example.test/bundles/masiliaibexaformbuilder/mail/hero-rings.png', $document['rings']);
        self::assertStringStartsWith('Voici une copie', $document['textDefaults']['fr']['recap_intro'], 'what a text is when it is empty: the translation in that language');
        self::assertNull($document['logo']);
        self::assertNull($document['hero']['source']);
    }

    public function testWhatTheSiteSetComesBackWithTheThumbnailsOfItsImages(): void
    {
        $this->editor()->save($this->site(), [
            'tokens' => ['primary' => '#111111'],
            'texts' => ['fr' => ['copyright' => '© Example Site']],
            'logo' => 3936,
            'hero' => ['source' => 'content', 'contentId' => 4001],
        ], 14);

        $document = $this->editor()->document($this->site());

        self::assertTrue($document['saved']);
        self::assertSame(['primary' => '#111111'], $document['tokens']);
        self::assertSame('© Example Site', $document['texts']['fr']['copyright']);
        self::assertSame(['contentId' => 3936, 'name' => 'Image 3936', 'thumbnail' => '/var/site/thumb.png', 'unavailable' => false], $document['logo']);
        self::assertSame('content', $document['hero']['source']);
        self::assertSame(4001, $document['hero']['image']['contentId']);
        self::assertSame(14, $this->store->find('example_group')?->updatedBy);
    }

    public function testNothingWrittenIsNotKept(): void
    {
        $settings = $this->editor()->parse($this->site(), ['tokens' => ['primary' => '', 'name' => null], 'texts' => ['fr' => ['copyright' => '   ']], 'logo' => null, 'hero' => ['source' => null]]);

        self::assertTrue($settings->isEmpty());
    }

    public function testASettingThatIsNotSafeInAStyleIsRefusedWithItsPath(): void
    {
        $this->assertProblems(['tokens' => ['primary' => 'red', 'font' => 'Arial; x:y', 'unknown' => '#fff', 'radius' => '8px']], ['tokens.primary', 'tokens.font', 'tokens.unknown']);
    }

    public function testATextMustBeShortPlainAndOfALanguageOfTheSite(): void
    {
        $this->assertProblems(['texts' => ['fr' => ['copyright' => str_repeat('a', 301), 'colour' => 'x', 'tagline' => "a\x00b", 'recap_intro' => 12], 'ar' => ['tagline' => 'x']]], [
            'texts.fr.copyright', 'texts.fr.colour', 'texts.fr.tagline', 'texts.fr.recap_intro', 'texts.ar',
        ]);
    }

    public function testAnImageMustBeAContentWithAnImage(): void
    {
        $this->assertProblems(['logo' => 12345, 'hero' => ['source' => 'content', 'contentId' => 'x']], ['logo', 'hero.contentId']);
        $this->assertProblems(['logo' => 'x'], ['logo']);
    }

    public function testTheHeroMustSayWhereItComesFromAndPickItWhenItIsAContent(): void
    {
        $this->assertProblems(['hero' => ['source' => 'sky']], ['hero.source']);
        $this->assertProblems(['hero' => ['source' => 'content']], ['hero.contentId']);
        self::assertNull($this->editor()->parse($this->site(), ['hero' => ['source' => 'rings', 'contentId' => 4001]])->hero, 'an image is kept only when the source is a content');
        self::assertSame('rings', $this->editor()->parse($this->site(), ['hero' => ['source' => 'rings']])->heroSource);
    }

    public function testTheLogoAndTheHeroAreImagesOfTheContentNeverAddresses(): void
    {
        $this->assertProblems(['tokens' => ['logo' => 'https://example.org/logo.png', 'hero' => 'https://example.org/hero.png', 'primary' => '#111111']], ['tokens.logo', 'tokens.hero']);
    }

    public function testAnImageThatWasSavedIsAcceptedAsItIsEvenWhenItCannotBeReadAnyMore(): void
    {
        $this->store->save(new MailSettings('example_group', [], [], 3936, MailSettings::HERO_CONTENT, 4001));

        // a person who changes a colour, with the images of the colleague that they cannot read (or that are gone)
        $editor = $this->mailEditor($this->store, [], $this->mailImageInfo([]));
        $settings = $editor->parse($this->site(), ['tokens' => ['primary' => '#111111'], 'logo' => 3936, 'hero' => ['source' => 'content', 'contentId' => 4001]]);

        self::assertSame(3936, $settings->logo);
        self::assertSame(4001, $settings->hero);
        // another image that cannot be read is still refused
        try {
            $editor->parse($this->site(), ['logo' => 777]);
            self::fail('a new image that cannot be read is refused');
        } catch (InvalidMailSettings $e) {
            self::assertSame(['logo'], array_column($e->problems, 'path'));
        }
    }

    public function testTheTextsAreTrimmedAndTheEmptyOnesLeftOut(): void
    {
        $settings = $this->editor()->parse($this->site(), ['texts' => ['en' => ['copyright' => '  © 2026  ', 'tagline' => ''], 'fr' => []]]);

        self::assertSame(['en' => ['copyright' => '© 2026']], $settings->texts);
    }

    public function testNothingIsWrittenWhenSomethingIsRefused(): void
    {
        try {
            $this->editor()->save($this->site(), ['tokens' => ['primary' => '#111111', 'radius' => 'big']], 1);
            self::fail('refused');
        } catch (InvalidMailSettings) {
        }

        self::assertNull($this->store->find('example_group'));
    }

    public function testASiteGoesBackToItsConfigAndTheDefaults(): void
    {
        $this->editor()->save($this->site(), ['tokens' => ['primary' => '#111111']], 1);
        self::assertTrue($this->editor()->hasSettings($this->site()));

        $this->editor()->reset($this->site());

        self::assertFalse($this->editor()->hasSettings($this->site()));
        self::assertNull($this->store->find('example_group'));
    }

    public function testASiteWithNoLanguageIsInEnglish(): void
    {
        self::assertSame([['code' => 'en', 'ibexa' => 'eng-GB']], $this->editor()->document($this->site(languages: []))['languages']);
    }
}
