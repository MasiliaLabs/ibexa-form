<?php

declare(strict_types=1);

namespace Masilia\IbexaFormBuilder\Tests\Admin;

use Masilia\IbexaFormBuilder\Admin\InvalidMailSettings;
use Masilia\IbexaFormBuilder\Admin\MailPreview;
use Masilia\IbexaFormBuilder\Tests\Support\BuildsMailAdmin;
use Masilia\IbexaFormBuilder\Tests\Support\InMemoryMailSettingsStore;
use PHPUnit\Framework\TestCase;

/** The preview draws the real mails of the package, with settings that are not saved, in the language asked. */
final class MailPreviewTest extends TestCase
{
    use BuildsMailAdmin;

    private function preview(?InMemoryMailSettingsStore $store = null): MailPreview
    {
        return $this->mailPreview($store ?? new InMemoryMailSettingsStore());
    }

    public function testTheMailOfTheTeamIsDrawnWithTheSettingsThatAreNotSaved(): void
    {
        $html = $this->preview()->html($this->site(), ['tokens' => ['primary' => '#ff0000', 'name' => 'Draft name'], 'texts' => ['en' => ['copyright' => '© draft']]], MailPreview::TEAM, 'eng-GB');

        self::assertStringContainsString('background-color: #ff0000', $html);
        self::assertStringContainsString('Draft name', $html);
        self::assertStringContainsString('© draft', $html);
        self::assertStringContainsString('Submission 128', $html);
        self::assertStringContainsString('brief-grid-storage.pdf', $html);
        self::assertStringContainsString('212 KB', $html, 'the team is told the size of the file');
    }

    public function testThePreviewCanBeClickedPartByPart(): void
    {
        $html = $this->preview()->html($this->site(), ['tokens' => ['name' => 'Draft name']], MailPreview::TEAM, 'eng-GB');

        foreach (['page', 'card', 'band', 'brand', 'tagline', 'title', 'content', 'footer', 'copyright'] as $slot) {
            self::assertStringContainsString('data-slot="'.$slot.'"', $html, $slot);
        }
        self::assertStringContainsString('Add a tagline', $html, 'an empty part is a place to click');
    }

    public function testTheRecapIsDrawnInTheLanguageAskedWithItsOwnTexts(): void
    {
        $settings = ['tokens' => ['name' => 'Example Site'], 'texts' => ['fr' => ['copyright' => '© texte'], 'en' => ['copyright' => '© text']]];

        $fr = $this->preview()->html($this->site(), $settings, MailPreview::RECAP, 'fre-FR');
        $en = $this->preview()->html($this->site(), $settings, MailPreview::RECAP, 'eng-GB');

        self::assertStringContainsString('Voici une copie', $fr);
        self::assertStringContainsString('© texte', $fr);
        self::assertStringNotContainsString('© text<', $fr);
        self::assertStringContainsString('Here is a copy of what you sent us.', $en);
        self::assertStringNotContainsString('KB', $fr, 'the recap does not name the size of the file');
        self::assertStringNotContainsString('Submission 128', $fr);
    }

    public function testWhatIsSavedIsReplacedByTheDraftNotMixedWithIt(): void
    {
        $store = new InMemoryMailSettingsStore(new \Masilia\IbexaFormBuilder\Settings\MailSettings('example_group', ['primary' => '#111111', 'accent' => '#D5C28D']));

        $html = $this->preview($store)->html($this->site(), ['tokens' => ['primary' => '#222222']], MailPreview::TEAM, 'eng-GB');

        self::assertStringContainsString('background-color: #222222', $html);
        self::assertStringNotContainsString('#111111', $html);
        self::assertStringNotContainsString('#D5C28D', $html, 'the draft is the whole of what the page shows');
    }

    public function testASettingThatIsNotValidIsRefusedBeforeAnythingIsDrawn(): void
    {
        $this->expectException(InvalidMailSettings::class);

        $this->preview()->html($this->site(), ['tokens' => ['primary' => 'red']], MailPreview::TEAM, 'eng-GB');
    }

    public function testThePreviewLeavesTheLanguageOfTheAdminAsItWas(): void
    {
        $preview = $this->preview();
        $this->mailTranslator()->setLocale('en');

        $preview->html($this->site(), [], MailPreview::RECAP, 'fre-FR');

        self::assertSame('en', $this->translator->getLocale(), 'the mail was drawn in French, the admin is left in its language');
    }
}
