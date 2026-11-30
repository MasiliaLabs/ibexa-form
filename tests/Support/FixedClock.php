<?php

declare(strict_types=1);

namespace Masilia\IbexaFormBuilder\Tests\Support;

use DateTimeImmutable;
use Psr\Clock\ClockInterface;

/** A clock that says the time the test sets. */
final class FixedClock implements ClockInterface
{
    public function __construct(private DateTimeImmutable $now)
    {
    }

    public function now(): DateTimeImmutable
    {
        return $this->now;
    }

    public function at(string $time): void
    {
        $this->now = new DateTimeImmutable($time);
    }
}
