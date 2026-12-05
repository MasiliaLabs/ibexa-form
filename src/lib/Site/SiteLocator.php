<?php

declare(strict_types=1);

namespace Masilia\IbexaFormBuilder\Site;

use Ibexa\Core\MVC\Symfony\SiteAccess\SiteAccessServiceInterface;
use Masilia\Contracts\IbexaSites\Site;
use Masilia\Contracts\IbexaSites\SiteRegistry;

/**
 * The site of the registry of sites that a siteaccess belongs to. A worker has no request, but Ibexa restores the siteaccess of the
 * message before the handler runs, so "the current siteaccess" is the one the form was sent on.
 *
 * @internal
 */
final readonly class SiteLocator
{
    public function __construct(private SiteRegistry $sites, private SiteAccessServiceInterface $siteAccesses)
    {
    }

    /** The site of the siteaccess being served; null for a siteaccess that is not in the registry (written in YAML) or none */
    public function current(): ?Site
    {
        return $this->forSiteaccess($this->siteAccesses->getCurrent()?->name);
    }

    /** The name of the siteaccess being served (the one Ibexa restored in a worker) */
    public function currentSiteaccess(): ?string
    {
        return $this->siteAccesses->getCurrent()?->name;
    }

    public function forSiteaccess(?string $siteaccess): ?Site
    {
        if ($siteaccess === null || $siteaccess === '') {
            return null;
        }
        foreach ($this->sites->list() as $site) {
            if ($site->siteaccess($siteaccess) !== null) {
                return $site;
            }
        }

        return null;
    }

    /** A site that has a siteaccess to speak for it; a site that has none (not served yet) is not one of the mails */
    public function find(string $identifier): ?Site
    {
        $site = $this->sites->find($identifier);

        return $site !== null && $site->siteaccesses !== [] ? $site : null;
    }

    /** @return list<Site> */
    public function all(): array
    {
        return array_values(array_filter($this->sites->list(), static fn (Site $site): bool => $site->siteaccesses !== []));
    }
}
