<?php

declare(strict_types=1);

namespace Plugins\SchoolMessaging\Application\Contracts;

/**
 * THE SERVICE ACCOUNT, used for exactly one thing: signing.
 *
 * ════════════════════════════════════════════════════════════════════════════
 * THE MODULE NEVER HOLDS THE KEY
 * ════════════════════════════════════════════════════════════════════════════
 *
 * A Firebase Admin service account is a private RSA key with a client e-mail
 * and a project id. The legacy loads it from an environment variable, a
 * constant, a file under `private/`, or an encrypted row in `app_secrets`
 * (`public/finance_chat/_common.php:123-132`, `api/services/firebase_credentials.php`).
 *
 * This port is the seam for that loader. The project's adapter reads the key
 * from wherever it keeps it and exposes three things: the project id, the
 * client e-mail, and a signature over bytes the module supplies. The module
 * builds the JWT and posts it; the key itself is never a value in this
 * codebase, in a test, or in a log.
 *
 * THE DEFAULT REFUSES (503), with the same message the legacy gives
 * (`token.php:48`): the chat is unavailable until the server has its key.
 */
interface FirebaseSigner
{
    public function projectId(): string;

    public function clientEmail(): string;

    /**
     * RS256 over `$signingInput` (the `header.payload` bytes, not yet encoded).
     * Returns the raw signature bytes; the caller base64url-encodes them.
     *
     * @throws \Plugins\SchoolMessaging\API\Exceptions\MessagingRefused when no key is available
     */
    public function sign(string $signingInput): string;
}
