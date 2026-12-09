<?php

declare(strict_types=1);

namespace Plugins\SchoolMessaging\API\Exceptions;

/**
 * Why a messaging or finance-chat operation was refused, with the status a
 * controller returns.
 *
 * ════════════════════════════════════════════════════════════════════════════
 * THE STATUS CODES ARE THE LEGACY'S, WHERE THE LEGACY HAS THEM
 * ════════════════════════════════════════════════════════════════════════════
 *
 *   403  "Accès réservé au comptable et à la Direction."  (`_common.php`, `unlock.php:29`)
 *   403  "Autorisation requise…"                          (`_common.php:95`)
 *   404  "Rapport introuvable." / "Dépense introuvable…"  (`report.php:36`, `expense.php:45`)
 *   429  "Trop d'essais incorrects…"                      (`unlock.php:34`, `:65`)
 *   422  malformed input
 *
 * Two are kept on purpose rather than by transcription:
 *
 *   — A WRONG PIN IS 401, not the legacy's HTTP 200 with `ok:false`
 *     (`unlock.php:38`, `:67-68`). A status code that says "success" to a
 *     client that is guessing codes is how a guesser's script learns to stop
 *     on the first 200 that is not a success. 401 says what happened.
 *   — A LOCKED PARTICIPANT IS 429, with the minutes left in the message.
 *
 * `reasonCode` (not `code`): a `readonly` property may not redeclare the
 * parent `Exception::$code`, which is a compile-time fatal on PHP 8.5.
 */
final class MessagingRefused extends \RuntimeException
{
    /** @param array<string, mixed> $context */
    private function __construct(
        string $message,
        public readonly int $status,
        public readonly string $reasonCode,
        public readonly array $context = [],
    ) {
        parent::__construct($message);
    }

    /** @param array<string, mixed> $context */
    public static function invalid(string $message, array $context = []): self
    {
        return new self($message, 422, 'messaging.invalid', $context);
    }

    public static function notFound(string $message): self
    {
        return new self($message, 404, 'messaging.not_found');
    }

    public static function notAllowed(string $message): self
    {
        return new self($message, 403, 'messaging.not_allowed');
    }

    /** A guest, or an identity no role maps to. Never a message with no sender. */
    public static function notAttributable(string $message): self
    {
        return new self($message, 403, 'messaging.not_attributable');
    }

    /**
     * The finance chat is locked for this session: the PIN has not been checked
     * (or its window has closed). The `context` tells the client to ask for the
     * code again — the legacy's `locked: true` (`_common.php:95`).
     */
    public static function authorisationRequired(string $message): self
    {
        return new self($message, 403, 'messaging.authorisation_required', ['locked' => true]);
    }

    /** A PIN gate refusal that is not a wrong code: the lock, or a locked-out participant. */
    public static function locked(string $message, int $lockSeconds = 0): self
    {
        return new self($message, 429, 'messaging.locked', ['retry_after_seconds' => $lockSeconds]);
    }

    /** @param array<string, mixed> $context */
    public static function wrongPin(string $message, array $context = []): self
    {
        return new self($message, 401, 'messaging.wrong_pin', $context);
    }

    public static function conflict(string $message): self
    {
        return new self($message, 409, 'messaging.conflict');
    }

    /**
     * A port this module needs is not bound, or refuses to answer. The
     * message says WHICH answer is missing, never a value.
     */
    public static function unavailable(string $message): self
    {
        return new self($message, 503, 'messaging.unavailable');
    }

    /** @return array<string, mixed> the error envelope's body */
    public function toArray(): array
    {
        return array_filter([
            'code'    => $this->reasonCode,
            'message' => $this->getMessage(),
            'context' => $this->context === [] ? null : $this->context,
        ], static fn (mixed $v): bool => $v !== null);
    }
}
