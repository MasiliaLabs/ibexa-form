<?php

declare(strict_types=1);

namespace Masilia\Contracts\IbexaFormBuilder\FieldKind;

use InvalidArgumentException;

/** The kinds of question the project knows. */
interface FieldKindRegistry
{
    public function has(string $identifier): bool;

    /** @throws InvalidArgumentException when no kind has this identifier */
    public function get(string $identifier): FieldKind;

    /** @return array<string, FieldKind> By identifier, in the order the builder shows them */
    public function all(): array;
}
