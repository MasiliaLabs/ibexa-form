<?php

declare(strict_types=1);

namespace Masilia\IbexaFormBuilder\FieldKind;

use InvalidArgumentException;
use LogicException;
use Masilia\Contracts\IbexaFormBuilder\FieldKind\FieldKind;
use Masilia\Contracts\IbexaFormBuilder\FieldKind\FieldKindRegistry;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

/**
 * The kinds of question: every service that implements {@see FieldKind}, in the order of its tag priority.
 *
 * @internal
 */
final class TaggedFieldKindRegistry implements FieldKindRegistry
{
    /** @var array<string, FieldKind> */
    private array $kinds = [];

    /** @param iterable<FieldKind> $kinds */
    public function __construct(#[AutowireIterator(FieldKind::TAG)] iterable $kinds)
    {
        foreach ($kinds as $kind) {
            $identifier = $kind->identifier();
            if (isset($this->kinds[$identifier])) {
                throw new LogicException(sprintf('Two kinds of question are named "%s": %s and %s.', $identifier, $this->kinds[$identifier]::class, $kind::class));
            }
            $this->kinds[$identifier] = $kind;
        }

        // The palette of the builder: by `position` in what the kind describes, the kinds of a project (no position) after.
        // uasort is stable, so two kinds at the same position stay in the order of their tag.
        uasort($this->kinds, static fn (FieldKind $a, FieldKind $b): int => ($a->describe()['position'] ?? PHP_INT_MAX) <=> ($b->describe()['position'] ?? PHP_INT_MAX));
    }

    public function has(string $identifier): bool
    {
        return isset($this->kinds[$identifier]);
    }

    public function get(string $identifier): FieldKind
    {
        return $this->kinds[$identifier] ?? throw new InvalidArgumentException(sprintf('There is no kind of question named "%s" (known: %s).', $identifier, $this->kinds === [] ? 'none' : implode(', ', array_keys($this->kinds))));
    }

    public function all(): array
    {
        return $this->kinds;
    }
}
