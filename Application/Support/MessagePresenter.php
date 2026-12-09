<?php

declare(strict_types=1);

namespace Plugins\SchoolMessaging\Application\Support;

use Plugins\SchoolMessaging\API\DTO\MessageView;
use Plugins\SchoolMessaging\Domain\Shared\Address;

/**
 * Rows → views. The only place a message's `sent`/`received` side is decided.
 */
final class MessagePresenter
{
    /** @param array<string, mixed> $row */
    public function message(array $row, Address $me): MessageView
    {
        $sender = (string) $row['sender_id'];

        return new MessageView(
            id:       (int) $row['id'],
            sender:   $sender,
            receiver: (string) $row['receiver_id'],
            text:     (string) $row['body'],
            type:     $sender === $me->toString() ? 'sent' : 'received',
            sentAt:   (string) $row['created_at'],
        );
    }
}
