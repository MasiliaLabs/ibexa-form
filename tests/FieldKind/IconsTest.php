<?php

declare(strict_types=1);

namespace Masilia\IbexaFormBuilder\Tests\FieldKind;

use Composer\InstalledVersions;
use Masilia\IbexaFormBuilder\Tests\Support\TestForms;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * The builder draws each kind of question with an icon of the admin of Ibexa: a name that the icon set does not have is drawn as
 * nothing (the empty place in the palette). The names go through the aliases of Ibexa (`mail` is `message-email`), and what they give
 * must be an icon of the set.
 *
 * The icon set is in `ibexa/admin-ui-assets`, which a project has and this package does not require: in a project, or with the path of
 * the sprite in IBEXA_ICONS_SPRITE, the test runs; without, it is skipped.
 */
final class IconsTest extends TestCase
{
    private const ALIASES = __DIR__.'/../../vendor/ibexa/admin-ui/src/bundle/Resources/config/icons_aliases.yaml';

    /** @return list<string> the ids of the icons of the set */
    private function iconSet(): array
    {
        $sprite = getenv('IBEXA_ICONS_SPRITE') ?: null;
        if ($sprite === null && InstalledVersions::isInstalled('ibexa/admin-ui-assets')) {
            $sprite = InstalledVersions::getInstallPath('ibexa/admin-ui-assets').'/src/bundle/Resources/public/vendors/ids-assets/dist/img/all-icons.svg';
        }
        if ($sprite === null || !is_file($sprite)) {
            self::markTestSkipped('The icon set of Ibexa (ibexa/admin-ui-assets) is not here.');
        }
        preg_match_all('/<symbol[^>]*\sid="([^"]+)"/', (string) file_get_contents($sprite), $found);

        return $found[1];
    }

    /** @return array<string, string> */
    private function aliases(): array
    {
        /** @var array{system: array{default: array{assets: array{icon_aliases: array<string, string>}}}} $config */
        $config = Yaml::parseFile(self::ALIASES);

        return $config['system']['default']['assets']['icon_aliases'];
    }

    public function testEveryKindIsDrawnWithAnIconOfTheSet(): void
    {
        $set = $this->iconSet();
        $aliases = $this->aliases();
        $kinds = (new TestForms())->kinds()->all();

        self::assertCount(14, $kinds);
        $missing = [];
        foreach ($kinds as $kind) {
            $icon = (string) $kind->describe()['icon'];
            if (!in_array($aliases[$icon] ?? $icon, $set, true)) {
                $missing[$kind->identifier()] = $icon;
            }
        }

        self::assertSame([], $missing, 'a kind whose icon is not in the set is drawn without one');
    }

    public function testNoTwoKindsShareAnIcon(): void
    {
        $icons = array_values(array_map(static fn ($kind): string => (string) $kind->describe()['icon'], (new TestForms())->kinds()->all()));

        self::assertSame($icons, array_values(array_unique($icons)), 'the palette tells the kinds apart by their icon');
    }
}
