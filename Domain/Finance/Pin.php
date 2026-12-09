<?php

declare(strict_types=1);

namespace Plugins\SchoolMessaging\Domain\Finance;

/**
 * THE SHAPE OF A PIN — exactly five ASCII digits.
 *
 * `staff_pin.php:47-49` (`elimu_is_valid_pin`) is the legacy rule, and it is
 * reproduced rather than widened. This class checks the SHAPE only. Whether the
 * code is RIGHT is a question for the port that owns the PIN
 * ({@see \Plugins\SchoolMessaging\Application\Contracts\PinVerifier}).
 *
 * The code is never stored, logged or echoed back. A refusal says the format
 * and nothing about what was typed.
 */
final class Pin
{
    public const LENGTH = 5;

    public static function isWellFormed(#[\SensitiveParameter] string $pin): bool
    {
        return strlen($pin) === self::LENGTH && ctype_digit($pin);
    }
}
