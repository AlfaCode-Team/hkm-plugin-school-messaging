<?php

declare(strict_types=1);

namespace Plugins\SchoolMessaging\Domain\Shared;

/**
 * "Did this request come from the page that is asking?" — for a credential.
 *
 * `finance_chat/token.php:17-22` refuses a token request whose `Origin` names a
 * different host, because the response IS a credential. An absent `Origin`
 * header is allowed, as the legacy allows it: same-origin fetches from older
 * browsers and non-browser clients do not always send one, and the session
 * cookie is still required.
 *
 * The comparison is host plus port, exactly as the legacy builds it
 * (`parse_url(HOST) . ':' . parse_url(PORT)`).
 */
final class SameOrigin
{
    public static function allows(string $origin, string $host): bool
    {
        if ($origin === '') {
            return true;
        }

        $parsedHost = parse_url($origin, PHP_URL_HOST);
        $port       = parse_url($origin, PHP_URL_PORT);

        if (!is_string($parsedHost)) {
            return false;
        }

        $authority = $parsedHost . ($port ? ':' . $port : '');

        return $authority === $host;
    }
}
