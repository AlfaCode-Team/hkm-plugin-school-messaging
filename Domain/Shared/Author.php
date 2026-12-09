<?php

declare(strict_types=1);

namespace Plugins\SchoolMessaging\Domain\Shared;

use Plugins\SchoolMessaging\API\Enums\Party;

/**
 * WHO IS ACTING — the signed-in participant, as this module understands them.
 *
 * Built in `Provider::register()` from the kernel's `Identity`, and NEVER from
 * `$_SESSION` or from a field in the request body. The legacy reads the sender
 * from the session (`send_message.php:6-15`) and, on `clear_unread.php:5-8`,
 * from the body — which is how any caller could mark any other user's
 * messages as read.
 *
 * A guest has no Author, and the Provider refuses to build one: a message with
 * no sender is not a message this module can store.
 *
 * THE CAPABILITIES ARE DECIDED HERE, once:
 *
 *   — finance is the Direction and the comptable (`_common.php:77`,
 *     `:54-65`); a teacher or a family asking for a report is refused;
 *   — only the comptable GENERATES a report or posts a dépense card
 *     (`report.php:45`), and both the Direction and the comptable may VIEW.
 */
final readonly class Author
{
    private const MAX_ID = 63;

    private function __construct(
        public Party $party,
        public string $id,
    ) {}

    /** @throws \InvalidArgumentException */
    public static function of(Party $party, string $id): self
    {
        $trimmed = trim($id);

        if ($trimmed === '' || strlen($trimmed) > self::MAX_ID) {
            throw new \InvalidArgumentException(
                "L'identifiant de l'auteur doit compter entre 1 et " . self::MAX_ID . ' caractères.',
            );
        }

        if (preg_match('/^[A-Za-z0-9][A-Za-z0-9_-]*$/', $trimmed) !== 1) {
            throw new \InvalidArgumentException("L'identifiant de l'auteur contient des caractères interdits.");
        }

        return new self($party, $trimmed);
    }

    public function address(): Address
    {
        return Address::of($this->party, $this->id);
    }

    public function mayUseFinance(): bool
    {
        return $this->party === Party::Admin || $this->party === Party::Comptable;
    }

    /** Only the comptable records a dépense, and so only the comptable generates a report. */
    public function mayGenerateReport(): bool
    {
        return $this->party === Party::Comptable;
    }

    public function mayPostExpenseCard(): bool
    {
        return $this->party === Party::Comptable;
    }
}
