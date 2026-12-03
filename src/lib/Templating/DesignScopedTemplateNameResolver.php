<?php

declare(strict_types=1);

namespace Masilia\IbexaFormBuilder\Templating;

use Ibexa\DesignEngine\Templating\TemplateNameResolverInterface;

/**
 * What `@ibexadesign/x` stands for, remembered by design.
 *
 * The resolver of the design engine of Ibexa remembers each name it resolved, by the name alone: for as long as a process lives,
 * `@ibexadesign/x` is the design of the first siteaccess that asked for it. A request lives for a site, but a worker of the queue
 * (or anything that changes the scope of the siteaccess) handles the messages of every site: the mail of the second would be written
 * with the design of the first. The siteaccess itself is not the problem: Ibexa stamps each message with the one of its request and
 * the worker restores it, so the design the config resolver answers is the right one.
 *
 * This decorator keeps one copy of the resolver of Ibexa for each design (cloned from the one it decorates, which it never uses:
 * the copy is pristine) and asks the copy of the design of the moment. Nothing else changes: it is the logic of Ibexa, with a memory
 * per design. It must stay the innermost decorator: the copy is shallow, so a decorator placed inside this one would share its memory.
 *
 * @internal
 */
final class DesignScopedTemplateNameResolver implements TemplateNameResolverInterface
{
    /** @var array<string, TemplateNameResolverInterface> */
    private array $resolvers = [];

    public function __construct(private readonly TemplateNameResolverInterface $inner)
    {
    }

    public function getCurrentDesign(): ?string
    {
        return $this->inner->getCurrentDesign();
    }

    public function resolveTemplateName(string $name): string
    {
        return $this->current()->resolveTemplateName($name);
    }

    public function isTemplateDesignNamespaced(string $name): bool
    {
        return $this->current()->isTemplateDesignNamespaced($name);
    }

    /** The resolver that remembers the names of the design of the moment. */
    private function current(): TemplateNameResolverInterface
    {
        return $this->resolvers[(string) $this->inner->getCurrentDesign()] ??= clone $this->inner;
    }
}
