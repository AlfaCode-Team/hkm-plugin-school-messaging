<?php

declare(strict_types=1);

namespace Plugins\SchoolMessaging\API\DTO;

/**
 * Every conversation the reader is a party to, newest first.
 *
 * ONE ROW PER COUNTERPART, and deliberately no message text in it: a list read
 * over a shoulder carries the address, the party kind, the unread count and the
 * time of the last message, and nothing a child or a family wrote.
 *
 * `party` is null when the counterpart's stored address does not parse (a legacy
 * row the importer has not repaired). The row is still listed, so it is counted
 * rather than hidden; its thread cannot be opened.
 *
 * `name` comes from the directory when the project has bound one, and is null
 * otherwise. It is never invented from the address.
 */
final readonly class ThreadListView
{
    /** @param list<array{address: string, party: ?string, name: ?string, unread: int, last_message_at: string}> $threads */
    public function __construct(public array $threads) {}

    /** @return array{threads: list<array{address: string, party: ?string, name: ?string, unread: int, last_message_at: string}>} */
    public function toArray(): array
    {
        return ['threads' => $this->threads];
    }
}
