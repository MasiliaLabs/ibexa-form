<?php

declare(strict_types=1);

namespace Masilia\IbexaFormBuilder\Tests\Support;

use Ibexa\Contracts\Core\Repository\Repository;
use Ibexa\Contracts\Core\Variation\VariationHandler;
use Ibexa\Core\MVC\Symfony\Locale\LocaleConverterInterface;
use Ibexa\Core\MVC\Symfony\SiteAccess;
use Ibexa\Core\MVC\Symfony\SiteAccess\SiteAccessServiceInterface;
use Masilia\Contracts\IbexaSites\Site;
use Masilia\Contracts\IbexaSites\SiteAccessDefinition;
use Masilia\Contracts\IbexaSites\SiteRegistry;
use Masilia\Contracts\IbexaSites\SiteStatus;
use Masilia\IbexaFormBuilder\Mail\MailImages;
use Masilia\IbexaFormBuilder\Mail\MailLook;
use Masilia\IbexaFormBuilder\Mail\MailTexts;
use Masilia\IbexaFormBuilder\Settings\MailSettingsStore;
use Masilia\IbexaFormBuilder\Site\SiteLocator;
use Masilia\IbexaFormBuilder\Site\SiteScope;
use Psr\Log\NullLogger;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\EventDispatcher\EventDispatcher;

/** The services that say how the mails of a site look, wired as the container does but on fakes (a test case that uses it). */
trait BuildsMailLook
{
    private function site(string $identifier = 'mattcch_group', string $siteaccess = 'mattcch', string $host = 'mattcch.ddev.site', array $languages = ['eng-GB', 'fre-FR']): Site
    {
        return new Site($identifier, 'MATTCCh', SiteStatus::Active, 795, 'mattcch', [new SiteAccessDefinition($siteaccess, $languages, $host)]);
    }

    private function localeConverter(): LocaleConverterInterface
    {
        $converter = $this->createMock(LocaleConverterInterface::class);
        $converter->method('convertToPOSIX')->willReturnCallback(static fn (string $code): ?string => ['eng-GB' => 'en_GB', 'fre-FR' => 'fr_FR', 'ara-MA' => 'ar_MA'][$code] ?? null);

        return $converter;
    }

    /** @param list<Site> $sites */
    private function siteLocator(array $sites, ?string $current): SiteLocator
    {
        $registry = $this->createMock(SiteRegistry::class);
        $registry->method('list')->willReturn($sites);
        $registry->method('find')->willReturnCallback(static function (string $identifier) use ($sites): ?Site {
            foreach ($sites as $site) {
                if ($site->identifier === $identifier) {
                    return $site;
                }
            }

            return null;
        });
        $accesses = $this->createMock(SiteAccessServiceInterface::class);
        $accesses->method('getCurrent')->willReturn($current === null ? null : new SiteAccess($current));

        return new SiteLocator($registry, $accesses);
    }

    private function siteScope(): SiteScope
    {
        $accesses = $this->createMock(SiteAccessServiceInterface::class);
        $accesses->method('exists')->willReturn(false); // no scope to change in a test: the callback just runs

        return new SiteScope($accesses, new EventDispatcher());
    }

    private function mailImages(?VariationHandler $variations = null, ?Repository $repository = null): MailImages
    {
        return new MailImages($repository ?? $this->createMock(Repository::class), $variations ?? $this->createMock(VariationHandler::class), $this->siteScope(), new ArrayAdapter(), new NullLogger());
    }

    /** @param array<string, mixed> $config the parameters of the config resolver (`mail.tokens.primary` => …) */
    private function mailLook(MailSettingsStore $store, array $config = [], ?MailImages $images = null): MailLook
    {
        return new MailLook(ArrayConfigResolver::settings($config), $store, $images ?? $this->mailImages(), new MailTexts($this->localeConverter()), new NullLogger());
    }
}
