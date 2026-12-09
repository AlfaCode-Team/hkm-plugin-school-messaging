<?php

declare(strict_types=1);

namespace Plugins\SchoolMessaging\Domain\Messaging;

/**
 * THE TEXT OF ONE MESSAGE. Personal data, and treated as such everywhere.
 *
 * A MESSAGE BODY IS PERSONAL DATA ABOUT A CHILD AND A FAMILY, and it must never
 * reach a log line, an error context, an exception message, an integration
 * event or a fixture a test prints. So:
 *
 *   — the constructor parameter that receives the raw text carries
 *     `#[\SensitiveParameter]`. Measured on PHP 8.5.12: without it,
 *     `json_encode($e->getTrace())` carries the WHOLE value, which is the
 *     first thing a Sentry-style collector serialises;
 *   — a refusal names a LENGTH or a FORMAT, never the value;
 *   — `GuardrailsTest` sweeps every log call, event constructor and
 *     `context:` array in the module for a body variable.
 *
 * THE LIMIT. The legacy has none (`send_message.php:18` trims and stops). The
 * Firestore chat caps a text at 4000 characters (`firebase/firestore.rules:104`),
 * and the same cap is applied here so the two surfaces agree.
 */
final readonly class Body
{
    public const MAX_CHARS = 4000;

    private function __construct(#[\SensitiveParameter] public string $text) {}

    /** @throws \InvalidArgumentException naming the LENGTH or the ENCODING only. */
    public static function from(#[\SensitiveParameter] string $raw): self
    {
        $text = trim($raw);

        if (!mb_check_encoding($text, 'UTF-8')) {
            throw new \InvalidArgumentException('Le message doit être en UTF-8 valide.');
        }

        $length = mb_strlen($text, 'UTF-8');

        if ($length === 0) {
            throw new \InvalidArgumentException('Le message est vide.');
        }

        if ($length > self::MAX_CHARS) {
            throw new \InvalidArgumentException(
                "Message trop long : {$length} caractères (" . self::MAX_CHARS . ' au maximum).',
            );
        }

        return new self($text);
    }

    public function length(): int
    {
        return mb_strlen($this->text, 'UTF-8');
    }
}
