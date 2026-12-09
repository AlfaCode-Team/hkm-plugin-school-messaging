<?php

declare(strict_types=1);

namespace Plugins\SchoolMessaging\Application\Support;

use Plugins\SchoolMessaging\API\Exceptions\MessagingRefused;

/**
 * Turns a Domain rejection into the module's own refusal.
 *
 * The Domain throws `\InvalidArgumentException` with a message that names a
 * FORMAT or a LENGTH and never a value (see `Body`, `Address`). This is the one
 * place those become a 422, so no caller has to repeat the catch and none can
 * forget it.
 */
final class Refuse
{
    /**
     * @template T
     * @param callable(): T $build
     * @return T
     * @throws MessagingRefused 422 when the Domain rejects the input
     */
    public static function invalid(callable $build): mixed
    {
        try {
            return $build();
        } catch (\InvalidArgumentException $e) {
            throw MessagingRefused::invalid($e->getMessage());
        }
    }
}
