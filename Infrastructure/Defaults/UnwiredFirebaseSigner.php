<?php

declare(strict_types=1);

namespace Plugins\SchoolMessaging\Infrastructure\Defaults;

use Plugins\SchoolMessaging\API\Exceptions\MessagingRefused;
use Plugins\SchoolMessaging\Application\Contracts\FirebaseSigner;

/**
 * The default {@see FirebaseSigner}: it REFUSES with 503, in the legacy's own
 * words (`finance_chat/token.php:48`).
 */
final readonly class UnwiredFirebaseSigner implements FirebaseSigner
{
    public function projectId(): string
    {
        throw $this->unbound();
    }

    public function clientEmail(): string
    {
        throw $this->unbound();
    }

    public function sign(string $signingInput): string
    {
        throw $this->unbound();
    }

    private function unbound(): MessagingRefused
    {
        return MessagingRefused::unavailable(
            'Messagerie indisponible : configuration Firebase manquante côté serveur.',
        );
    }
}
