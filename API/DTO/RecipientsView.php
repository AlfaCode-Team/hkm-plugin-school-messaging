<?php

declare(strict_types=1);

namespace Plugins\SchoolMessaging\API\DTO;

/**
 * Everyone the reader may write to, newest conversation first, with the unread
 * count and the last message time beside each name.
 */
final readonly class RecipientsView
{
    /** @param list<array{address: string, name: string, unread: int, last_message_at: ?string}> $recipients */
    public function __construct(public array $recipients) {}

    /** @return list<array{address: string, name: string, unread: int, last_message_at: ?string}> */
    public function toArray(): array
    {
        return $this->recipients;
    }
}
