<?php

declare(strict_types=1);

namespace Plugins\SchoolMessaging\Domain\Messaging;

use Plugins\SchoolMessaging\Domain\Shared\Address;

/**
 * A ONE-TO-ONE CONVERSATION: two addresses, and one identifier for both
 * directions of it.
 *
 * The id is the two addresses sorted and joined with `__`
 * (`firebase/chat.php:516`, `getConversationId`). The MySQL side never stores
 * it — `messages` holds each message with its sender and receiver — but the
 * identifier is what a client keys its screen on, and the Firestore chat it
 * sits beside already uses this shape, so a single conversation has one name
 * on both surfaces.
 *
 * A conversation with oneself is refused. The legacy allows it
 * (`send_message.php:20` checks for an empty receiver and nothing else), and
 * the result is an unread marker addressed to its own sender.
 */
final readonly class Conversation
{
    private function __construct(
        private Address $first,
        private Address $second,
    ) {}

    /** @throws \InvalidArgumentException when both ends are the same address. */
    public static function between(Address $a, Address $b): self
    {
        if ($a->equals($b)) {
            throw new \InvalidArgumentException('On ne peut pas écrire à soi-même.');
        }

        $sorted = [$a->toString(), $b->toString()];
        sort($sorted, SORT_STRING);

        return new self(
            Address::parse($sorted[0]),
            Address::parse($sorted[1]),
        );
    }

    public function id(): string
    {
        return $this->first->toString() . '__' . $this->second->toString();
    }

    public function includes(Address $address): bool
    {
        return $this->first->equals($address) || $this->second->equals($address);
    }

    /** @throws \InvalidArgumentException when `$me` is not one of the two ends. */
    public function peerOf(Address $me): Address
    {
        if ($this->first->equals($me)) {
            return $this->second;
        }

        if ($this->second->equals($me)) {
            return $this->first;
        }

        throw new \InvalidArgumentException('Cette conversation ne vous concerne pas.');
    }
}
