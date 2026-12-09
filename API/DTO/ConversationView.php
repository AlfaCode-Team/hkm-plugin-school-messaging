<?php

declare(strict_types=1);

namespace Plugins\SchoolMessaging\API\DTO;

/** A conversation, oldest message first. */
final readonly class ConversationView
{
    /** @param list<MessageView> $messages */
    public function __construct(
        public string $conversationId,
        public string $peer,
        public array $messages,
    ) {}

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'conversation_id' => $this->conversationId,
            'peer'            => $this->peer,
            'messages'        => array_map(static fn (MessageView $m): array => $m->toArray(), $this->messages),
        ];
    }
}
