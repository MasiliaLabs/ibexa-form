<?php

declare(strict_types=1);

namespace Masilia\IbexaFormBuilder\Tests\Bundle;

use Masilia\Bundle\IbexaFormBuilder\DependencyInjection\Configuration;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\Config\Definition\Processor;

final class ConfigurationTest extends TestCase
{
    /**
     * @param array<string, mixed> $config
     *
     * @return array<string, mixed>
     */
    private function process(array $config): array
    {
        return (new Processor())->processConfiguration(new Configuration(), [$config]);
    }

    public function testASiteSaysItsSettingsUnderItsScope(): void
    {
        $config = $this->process(['system' => ['default' => [
            'from_address' => 'contact@example.org',
            'uploads' => ['max_size' => 8, 'mime_types' => ['application/pdf']],
            'rate_limit' => ['limit' => 5, 'interval' => '1 minute'],
        ]]]);

        self::assertSame('contact@example.org', $config['system']['default']['from_address']);
        self::assertSame(8, $config['system']['default']['uploads']['max_size']);
        self::assertSame(['application/pdf'], $config['system']['default']['uploads']['mime_types']);
        self::assertSame(5, $config['system']['default']['rate_limit']['limit']);
    }

    public function testASettingNobodySaysIsNotInTheConfiguration(): void
    {
        // no default in the tree: a scope that does not say a setting leaves it to the scope below
        $config = $this->process(['system' => ['site' => ['admin_notification' => true]]]);

        self::assertSame(['admin_notification' => true], $config['system']['site']);
    }

    public function testABoundIsEnforced(): void
    {
        $this->expectException(InvalidConfigurationException::class);

        $this->process(['system' => ['default' => ['limits' => ['max_fields' => 0]]]]);
    }

    public function testAnUnknownSettingIsRefused(): void
    {
        $this->expectException(InvalidConfigurationException::class);

        $this->process(['system' => ['default' => ['nope' => 1]]]);
    }
}
