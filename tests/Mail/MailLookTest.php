<?php

declare(strict_types=1);

namespace Masilia\IbexaFormBuilder\Tests\Mail;

use Ibexa\Contracts\Core\Repository\ContentService;
use Ibexa\Contracts\Core\Repository\Repository;
use Ibexa\Contracts\Core\Repository\Values\Content\Field;
use Ibexa\Contracts\Core\Variation\Values\ImageVariation;
use Ibexa\Contracts\Core\Variation\VariationHandler;
use Ibexa\Core\Repository\Values\Content\Content;
use Ibexa\Core\Repository\Values\Content\VersionInfo;
use Masilia\IbexaFormBuilder\Settings\FormBuilderSettings;
use Masilia\IbexaFormBuilder\Settings\MailSettings;
use Masilia\IbexaFormBuilder\Tests\Support\BuildsMailLook;
use Masilia\IbexaFormBuilder\Tests\Support\InMemoryMailSettingsStore;
use PHPUnit\Framework\TestCase;

final class MailLookTest extends TestCase
{
    use BuildsMailLook;

    public function testASiteThatSetNothingHasTheConfigThenTheDefaults(): void
    {
        $view = $this->mailLook(new InMemoryMailSettingsStore(), ['mail.tokens.primary' => '#065f46'])->view($this->site(), 'eng-GB');

        self::assertSame('#065f46', $view->tokens['primary'], 'the config');
        self::assertSame(FormBuilderSettings::MAIL_TOKENS['text'], $view->tokens['text'], 'the default');
        self::assertSame([], $view->texts);
    }

    public function testWhatTheAdminSetIsBeforeTheConfig(): void
    {
        $store = new InMemoryMailSettingsStore(new MailSettings('mattcch_group', ['primary' => '#111111', 'name' => 'Admin']));

        $view = $this->mailLook($store, ['mail.tokens.primary' => '#065f46', 'mail.tokens.accent' => '#D5C28D', 'mail.tokens.name' => 'Config'])->view($this->site(), 'eng-GB');

        self::assertSame('#111111', $view->tokens['primary']);
        self::assertSame('Admin', $view->tokens['name']);
        self::assertSame('#D5C28D', $view->tokens['accent'], 'what the admin did not say stays what the config said');
    }

    public function testAnotherSiteIsNotAffected(): void
    {
        $store = new InMemoryMailSettingsStore(new MailSettings('other_group', ['primary' => '#111111']));

        self::assertSame(FormBuilderSettings::MAIL_TOKENS['primary'], $this->mailLook($store)->view($this->site(), 'eng-GB')->tokens['primary']);
    }

    public function testAValueThatIsNotSafeInAStyleIsNotUsed(): void
    {
        $store = new InMemoryMailSettingsStore(new MailSettings('mattcch_group', ['primary' => '#fff;background:url(x)', 'font' => "Arial'", 'radius' => '12px', 'bogus' => 'x']));

        $view = $this->mailLook($store, ['mail.tokens.primary' => '#065f46'])->view($this->site(), 'eng-GB');

        self::assertSame('#065f46', $view->tokens['primary'], 'the config, not the dangerous value');
        self::assertSame(FormBuilderSettings::MAIL_TOKENS['font'], $view->tokens['font']);
        self::assertSame('12px', $view->tokens['radius'], 'the good value next to a bad one is used');
        self::assertArrayNotHasKey('bogus', $view->tokens);
    }

    public function testAnEmptyValueDoesNotEmptyAColourButMayRemoveTheNameOrTheAccent(): void
    {
        $store = new InMemoryMailSettingsStore(new MailSettings('mattcch_group', ['primary' => '', 'name' => '', 'accent' => '']));

        $view = $this->mailLook($store, ['mail.tokens.primary' => '#065f46', 'mail.tokens.name' => 'Config', 'mail.tokens.accent' => '#D5C28D'])->view($this->site(), 'eng-GB');

        self::assertSame('#065f46', $view->tokens['primary']);
        self::assertSame('', $view->tokens['name']);
        self::assertSame('', $view->tokens['accent']);
    }

    public function testTheTextsAreThoseOfTheLanguageOfTheMail(): void
    {
        $store = new InMemoryMailSettingsStore(new MailSettings('mattcch_group', [], ['en' => ['copyright' => 'EN'], 'fr' => ['copyright' => 'FR']]));

        self::assertSame(['copyright' => 'FR'], $this->mailLook($store)->view($this->site(), 'fre-FR')->texts);
        self::assertSame(['copyright' => 'EN'], $this->mailLook($store)->view($this->site(), 'eng-GB')->texts);
    }

    public function testTheHeroIsChosenByItsSource(): void
    {
        $config = ['mail.tokens.hero' => 'https://config.example/hero.png'];
        $look = fn (MailSettings $set) => $this->mailLook(new InMemoryMailSettingsStore($set), $config)->view($this->site(), 'eng-GB')->tokens['hero'];

        self::assertSame('', $look(new MailSettings('mattcch_group', [], [], null, MailSettings::HERO_NONE)));
        self::assertSame('https://mattcch.ddev.site/bundles/masiliaibexaformbuilder/mail/hero-rings.png', $look(new MailSettings('mattcch_group', [], [], null, MailSettings::HERO_RINGS)));
        self::assertSame('https://config.example/hero.png', $look(new MailSettings('mattcch_group', ['primary' => '#111111'])), 'no source said: the config');
        self::assertSame('https://config.example/hero.png', $look(new MailSettings('mattcch_group', [], [], null, MailSettings::HERO_CONTENT, 7)), 'an image that cannot be found: the config');
    }

    public function testTheImagesOfAContentAreFoundInTheVariationsOfTheConfig(): void
    {
        $contents = $this->createMock(ContentService::class);
        $contents->method('loadContent')->willReturn(new Content([
            'internalFields' => [new Field(['fieldDefIdentifier' => 'image', 'fieldTypeIdentifier' => 'ibexa_image', 'value' => (object) ['id' => 1], 'languageCode' => 'eng-GB'])],
            'versionInfo' => new VersionInfo(),
        ]));
        $repository = $this->createMock(Repository::class);
        $repository->method('getContentService')->willReturn($contents);
        $repository->method('sudo')->willReturnCallback(static fn (callable $callback) => $callback($repository));
        $variations = $this->createMock(VariationHandler::class);
        $asked = [];
        $variations->method('getVariation')->willReturnCallback(static function ($field, $version, string $name) use (&$asked): ImageVariation {
            $asked[] = $name;

            return new ImageVariation(['uri' => '/var/site/'.$name.'.png']);
        });
        $store = new InMemoryMailSettingsStore(new MailSettings('mattcch_group', [], [], 10, MailSettings::HERO_CONTENT, 11));

        $view = $this->mailLook($store, ['mail.hero_variation' => 'mail_hero'], $this->mailImages($variations, $repository))->view($this->site(), 'eng-GB');

        self::assertSame('https://mattcch.ddev.site/var/site/large.png', $view->tokens['logo'], 'the logo, large by default');
        self::assertSame('https://mattcch.ddev.site/var/site/mail_hero.png', $view->tokens['hero'], 'the image behind the title, in the variation of the config');
        self::assertSame(['large', 'mail_hero'], $asked);
    }

    public function testAnAddressMadeFromAContentIsCheckedLikeTheOthers(): void
    {
        // a hero address with a semicolon would close the declaration in the style: the rules of the tokens refuse it
        self::assertFalse(\Masilia\IbexaFormBuilder\Settings\MailTokenRules::valid('hero', 'https://x.org/a.png;color:red'));
        self::assertTrue(\Masilia\IbexaFormBuilder\Settings\MailTokenRules::valid('hero', 'https://x.org/var/it%27s.png'));
    }

    public function testATableThatCannotBeReadDoesNotStopTheMail(): void
    {
        $store = new class implements \Masilia\IbexaFormBuilder\Settings\MailSettingsStore {
            public function find(string $site): ?MailSettings
            {
                throw new \Doctrine\DBAL\Exception('Table masilia_form_mail_settings doesn\'t exist');
            }

            public function save(MailSettings $settings): void
            {
            }

            public function delete(string $site): void
            {
            }
        };

        $view = $this->mailLook($store, ['mail.tokens.primary' => '#065f46'])->view($this->site(), 'eng-GB');

        self::assertSame('#065f46', $view->tokens['primary'], 'the config, as if the admin had set nothing');
    }

    public function testADraftIsUsedInPlaceOfWhatIsSaved(): void
    {
        $store = new InMemoryMailSettingsStore(new MailSettings('mattcch_group', ['primary' => '#111111']));

        $view = $this->mailLook($store)->view($this->site(), 'eng-GB', null, new MailSettings('mattcch_group', ['primary' => '#222222']));

        self::assertSame('#222222', $view->tokens['primary'], 'a preview shows what is not saved yet');
    }
}
