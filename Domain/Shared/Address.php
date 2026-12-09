<?php

declare(strict_types=1);

namespace Plugins\SchoolMessaging\Domain\Shared;

use Plugins\SchoolMessaging\API\Enums\Party;

/**
 * WHO A MESSAGE IS ADDRESSED TO — and FROM — as one value.
 *
 * `A_5`, `T_12`, `P_689ec97ace23c`, `C_44`. The prefix says what the id is, so
 * a school 5 and a teacher 5 are different addresses.
 *
 * THE LEGACY HAS NO SUCH DISTINCTION. `messages.sender_id` and
 * `receiver_id` hold a bare id, and `get_recipients.php` builds the admin list
 * from teachers and families side by side (`CAST(t.teacher_id AS CHAR)`,
 * `CAST(f.family_id AS CHAR)`), so two rows can share an id across kinds.
 * {@see \Plugins\SchoolMessaging\Infrastructure\Persistence\DataQualityRepository}
 * counts the rows that are not in this form.
 *
 * The pattern is the one the id may take in a URL segment too: letters,
 * digits, `_` and `-`, one to sixty-three characters after the prefix. No
 * slash, no dot, nothing that a path or a file name would give meaning to.
 */
final readonly class Address
{
    private const PATTERN = '/^[ATPC]_[A-Za-z0-9][A-Za-z0-9_-]{0,62}$/';

    private function __construct(
        public Party $party,
        public string $id,
    ) {}

    /**
     * @throws \InvalidArgumentException when the text is not an address.
     *         The message names the FORMAT, never the value.
     */
    public static function parse(string $raw): self
    {
        $text = trim($raw);

        if (preg_match(self::PATTERN, $text) !== 1) {
            throw new \InvalidArgumentException(
                'Destinataire invalide : une adresse a la forme « T_12 », « P_… », « A_… » ou « C_… ».',
            );
        }

        $party = Party::fromPrefix($text[0]);

        if ($party === null) {
            // Unreachable: the pattern admits only the four prefixes above.
            // Kept so that a future prefix added to the pattern alone fails
            // loudly instead of building an address with no party.
            throw new \InvalidArgumentException('Destinataire invalide.');
        }

        return new self($party, substr($text, 2));
    }

    public static function of(Party $party, string $id): self
    {
        return self::parse($party->prefix() . '_' . trim($id));
    }

    public function toString(): string
    {
        return $this->party->prefix() . '_' . $this->id;
    }

    public function equals(self $other): bool
    {
        return $this->party === $other->party && $this->id === $other->id;
    }

    public function __toString(): string
    {
        return $this->toString();
    }
}
