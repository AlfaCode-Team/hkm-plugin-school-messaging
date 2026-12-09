<?php

declare(strict_types=1);

namespace Plugins\SchoolMessaging\API\DTO;

/**
 * One message as the conversation screen shows it.
 *
 * `type` is `sent` or `received`, from the reader's side — the legacy's own
 * vocabulary (`get_messages.php:43`), kept because the existing screen reads it.
 * `sent_at` is the full timestamp; `time` is the `HH:MM` the bubble shows.
 */
final readonly class MessageView
{
    public function __construct(
        public int $id,
        public string $sender,
        public string $receiver,
        #[\SensitiveParameter]
        public string $text,
        public string $type,
        public string $sentAt,
    ) {}

    /** @return array<string, int|string> */
    public function toArray(): array
    {
        return [
            'id'        => $this->id,
            'sender'    => $this->sender,
            'receiver'  => $this->receiver,
            'text'      => $this->text,
            'type'      => $this->type,
            'time_full' => $this->sentAt,
            'time'      => substr($this->sentAt, 11, 5),
        ];
    }
}
