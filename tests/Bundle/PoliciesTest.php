<?php

declare(strict_types=1);

namespace Masilia\IbexaFormBuilder\Tests\Bundle;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

final class PoliciesTest extends TestCase
{
    private const ROOT = __DIR__.'/../../src/bundle/Resources/';

    public function testTheMailsHaveTheirFunctionWithoutLimitation(): void
    {
        $policies = Yaml::parseFile(self::ROOT.'config/policies.yaml');

        self::assertArrayHasKey('manage_mails', $policies['masilia_form']);
        self::assertNull($policies['masilia_form']['manage_mails'], 'the mails are those of a site, not of a section or a subtree');
        self::assertSame(['Section', 'Subtree'], $policies['masilia_form']['read_submissions']);
    }

    public function testEveryFunctionIsNamedInTheRoleEditorInBothLanguages(): void
    {
        $functions = array_keys(Yaml::parseFile(self::ROOT.'config/policies.yaml')['masilia_form']);

        foreach (['en', 'fr'] as $locale) {
            $xliff = (string) file_get_contents(self::ROOT.'translations/forms.'.$locale.'.xlf');
            foreach ($functions as $function) {
                self::assertStringContainsString('id="role.policy.masilia_form.'.$function.'"', $xliff, $function.' '.$locale);
            }
        }
    }
}
