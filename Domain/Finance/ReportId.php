<?php

declare(strict_types=1);

namespace Plugins\SchoolMessaging\Domain\Finance;

/**
 * THE IDENTIFIER OF ONE IMMUTABLE REPORT SNAPSHOT.
 *
 * `FR` and twenty lower-case hex characters: ten random bytes
 * (`finance_chat/report.php:203`, `_common.php:166`). The chat message carries
 * this and nothing else of the figures, so the id is also the only thing a
 * client may send back to read a report — which is why it is parsed against a
 * pattern before it reaches the database.
 */
final readonly class ReportId
{
    public const PATTERN = '/^FR[0-9a-f]{20}$/';

    private function __construct(public string $value) {}

    public static function fresh(): self
    {
        return new self('FR' . bin2hex(random_bytes(10)));
    }

    /** Null for anything that is not a report id — the caller answers 404, not 422. */
    public static function parse(string $raw): ?self
    {
        return preg_match(self::PATTERN, $raw) === 1 ? new self($raw) : null;
    }
}
