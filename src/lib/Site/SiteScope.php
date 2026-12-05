<?php

declare(strict_types=1);

namespace Masilia\IbexaFormBuilder\Site;

use Ibexa\Core\MVC\Symfony\Event\ScopeChangeEvent;
use Ibexa\Core\MVC\Symfony\MVCEvents;
use Ibexa\Core\MVC\Symfony\SiteAccess\SiteAccessServiceInterface;
use Masilia\Contracts\IbexaSites\Site;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * Runs something as if a siteaccess of a site were the one being served (its design, its images, its settings), the way Ibexa does it for a
 * preview: a scope-change event, then the restore. The admin that previews the mails of a site does not run in that site.
 *
 * @internal
 */
final readonly class SiteScope
{
    public function __construct(private SiteAccessServiceInterface $siteAccesses, private EventDispatcherInterface $events)
    {
    }

    /**
     * @template T
     *
     * @param callable(): T $callback
     *
     * @return T
     */
    public function run(Site $site, callable $callback, ?string $siteaccess = null): mixed
    {
        $name = $siteaccess ?? self::front($site);
        if ($name === null || !$this->siteAccesses->exists($name)) {
            return $callback();
        }

        $event = new ScopeChangeEvent($this->siteAccesses->get($name));
        $this->events->dispatch($event, MVCEvents::CONFIG_SCOPE_CHANGE);
        try {
            return $callback();
        } finally {
            $this->events->dispatch($event, MVCEvents::CONFIG_SCOPE_RESTORE);
        }
    }

    /** The first front siteaccess of the site: the one that speaks for it when nothing says another */
    public static function front(Site $site): ?string
    {
        return $site->siteaccessNames()[0] ?? null;
    }
}
