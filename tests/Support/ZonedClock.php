<?php

declare(strict_types=1);

namespace Plugins\SchoolMessaging\Tests\Support;

use AlfacodeTeam\PhpServicePlatform\Kernel\Ports\ClockPort;

/**
 * A clock that answers in a NAMED timezone. {@see \AlfacodeTeam\Ground\Fakes\FrozenClock}
 * is always UTC, which makes a conversion to UTC unobservable; this one is not.
 */
final class ZonedClock implements ClockPort
{
    public function __construct(
        private readonly string $at,
        private readonly string $zone,
    ) {}

    public function now(): \DateTimeImmutable
    {
        return new \DateTimeImmutable($this->at, new \DateTimeZone($this->zone));
    }

    public function timestamp(): int
    {
        return $this->now()->getTimestamp();
    }
}
