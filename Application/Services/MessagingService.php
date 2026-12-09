<?php

declare(strict_types=1);

namespace Plugins\SchoolMessaging\Application\Services;

use AlfacodeTeam\PhpServicePlatform\Kernel\Database\TransactionManager;
use AlfacodeTeam\PhpServicePlatform\Kernel\Ports\ClockPort;
use Plugins\SchoolMessaging\API\DTO\ConversationView;
use Plugins\SchoolMessaging\API\DTO\MessageView;
use Plugins\SchoolMessaging\API\DTO\RecipientsView;
use Plugins\SchoolMessaging\API\DTO\SendMessageCommand;
use Plugins\SchoolMessaging\API\DTO\ThreadListView;
use Plugins\SchoolMessaging\API\Enums\Party;
use Plugins\SchoolMessaging\API\Exceptions\MessagingRefused;
use Plugins\SchoolMessaging\Application\Contracts\MessageNotifier;
use Plugins\SchoolMessaging\Application\Contracts\RecipientDirectory;
use Plugins\SchoolMessaging\Application\Support\MessagePresenter;
use Plugins\SchoolMessaging\Application\Support\Refuse;
use Plugins\SchoolMessaging\Domain\Messaging\Body;
use Plugins\SchoolMessaging\Domain\Messaging\Conversation;
use Plugins\SchoolMessaging\Domain\Shared\Address;
use Plugins\SchoolMessaging\Domain\Shared\Author;
use Plugins\SchoolMessaging\Infrastructure\Persistence\DataQualityRepository;
use Plugins\SchoolMessaging\Infrastructure\Persistence\MessageRepository;
use Plugins\SchoolMessaging\Infrastructure\Persistence\UnreadRepository;

/**
 * The internal messages: send, read, mark read, count, list recipients, and the
 * push that follows a message.
 *
 * ════════════════════════════════════════════════════════════════════════════
 * WHAT THE LEGACY DID, AND WHAT IS CHECKED NOW
 * ════════════════════════════════════════════════════════════════════════════
 *
 *   send         the legacy never asked whether the receiver was reachable
 *                (`send_message.php:17-30`). Now {@see RecipientDirectory::canReach()}
 *                is asked on every send, and a refusal is 403.
 *   markRead     the legacy took the receiver from the body (`clear_unread.php:7-8`)
 *                and checked no session. Now the receiver IS the reader.
 *   conversation the legacy returned every message, unbounded (`get_messages.php:19-26`).
 *                Now the latest 500 at most, oldest first.
 *
 * The message INSERT and the unread marker are one transaction, which the legacy
 * issued as two statements with no transaction (`send_message.php:29`, `:33`).
 */
final class MessagingService
{
    public function __construct(
        private readonly MessageRepository $messages,
        private readonly UnreadRepository $unread,
        private readonly RecipientDirectory $directory,
        private readonly MessageNotifier $notifier,
        private readonly TransactionManager $transaction,
        private readonly ClockPort $clock,
        private readonly MessagePresenter $presenter,
        private readonly DataQualityRepository $quality,
        private readonly Author $author,
    ) {}

    public function send(SendMessageCommand $command): MessageView
    {
        $me   = $this->author->address();
        $to   = Refuse::invalid(static fn (): Address => Address::parse($command->receiver));
        Refuse::invalid(static fn (): Conversation => Conversation::between($me, $to));
        $body = Refuse::invalid(static fn (): Body => Body::from($command->text));

        if (!$this->directory->canReach($me, $to)) {
            throw MessagingRefused::notAllowed('Ce destinataire ne fait pas partie de vos contacts.');
        }

        $at = $this->clock->now();

        $this->transaction->begin();

        try {
            $id = $this->messages->insert($me, $to, $body, $at);
            $this->unread->mark($me, $to);
            $this->transaction->commit();
        } catch (\Throwable $e) {
            $this->transaction->rollback();

            throw $e;
        }

        return $this->presenter->message([
            'id'          => $id,
            'sender_id'   => $me->toString(),
            'receiver_id' => $to->toString(),
            'body'        => $body->text,
            'created_at'  => $at->format('Y-m-d H:i:s'),
        ], $me);
    }

    public function conversation(string $peer, int $limit): ConversationView
    {
        $me   = $this->author->address();
        $with = Refuse::invalid(static fn (): Address => Address::parse($peer));
        $conv = Refuse::invalid(static fn (): Conversation => Conversation::between($me, $with));

        $this->assertReachable($me, $with);

        $rows = $this->messages->conversation($me, $with, $limit);

        return new ConversationView(
            $conv->id(),
            $with->toString(),
            array_map(fn (array $row): MessageView => $this->presenter->message($row, $me), $rows),
        );
    }

    public function markRead(string $peer): void
    {
        $me   = $this->author->address();
        $with = Refuse::invalid(static fn (): Address => Address::parse($peer));

        // The markers that go are those addressed TO the reader, from the peer.
        $this->unread->clearFrom($with, $me);
    }

    public function unreadTotal(): int
    {
        return $this->unread->totalFor($this->author->address());
    }

    /**
     * The reader's conversations, newest first: one row per counterpart that has
     * ever exchanged a message with them, in either direction.
     *
     * This reads ONLY the messages and the unread markers, so it needs no
     * directory and answers on an unwired project. It is the reader's own
     * history, so there is no reachability check here: a conversation the reader
     * was party to stays listed. Opening one still asks the directory.
     *
     * No message text is read. The rows carry the counterpart's address, the
     * kind of party, the unread count and the time, and nothing else.
     */
    public function threads(): ThreadListView
    {
        $me     = $this->author->address();
        $unread = $this->unread->bySender($me);
        $names  = $this->namesFromDirectory($me);
        $rows   = [];

        foreach ($this->lastActivityByPeer($me) as $peer => $at) {
            // PHP turns a numeric-string key into an int, so the key is cast back.
            $key = (string) $peer;

            if ($key === $me->toString()) {
                continue;
            }

            $rows[] = [
                'address'         => $key,
                'party'           => $this->partyOf($key),
                'name'            => $names[$key] ?? null,
                'unread'          => $unread[$key] ?? 0,
                'last_message_at' => (string) $at,
            ];
        }

        usort($rows, static function (array $a, array $b): int {
            $byTime = $b['last_message_at'] <=> $a['last_message_at'];

            return $byTime !== 0 ? $byTime : strcmp($a['address'], $b['address']);
        });

        return new ThreadListView($rows);
    }

    public function recipients(): RecipientsView
    {
        $me      = $this->author->address();
        $unread  = $this->unread->bySender($me);
        $lastAt  = $this->lastActivityByPeer($me);
        $rows    = [];

        foreach ($this->directory->reachableFrom($me) as $entry) {
            $key = $entry->address->toString();

            $rows[] = [
                'address'         => $key,
                'name'            => $entry->name,
                'unread'          => $unread[$key] ?? 0,
                'last_message_at' => $lastAt[$key] ?? null,
            ];
        }

        // Newest conversation first; people never written to after the others, by name.
        usort($rows, static function (array $a, array $b): int {
            $byTime = ($b['last_message_at'] ?? '') <=> ($a['last_message_at'] ?? '');

            return $byTime !== 0 ? $byTime : strcmp((string) $a['name'], (string) $b['name']);
        });

        return new RecipientsView($rows);
    }

    public function notifyDirect(string $receiver): int
    {
        $me = $this->author->address();
        $to = Refuse::invalid(static fn (): Address => Address::parse($receiver));

        $this->assertReachable($me, $to);

        return $this->notifier->notifyDirect($to) ? 1 : 0;
    }

    /**
     * Rows this module can see are wrong. Admin only: the counts name no person,
     * but the question "how much of the history is unreadable" is the Direction's.
     *
     * @return array<string, int>
     */
    public function dataQuality(): array
    {
        if ($this->author->party !== Party::Admin) {
            throw MessagingRefused::notAllowed('Réservé à la Direction.');
        }

        return $this->quality->report();
    }

    private function assertReachable(Address $me, Address $peer): void
    {
        if (!$this->directory->canReach($me, $peer)) {
            throw MessagingRefused::notAllowed('Ce destinataire ne fait pas partie de vos contacts.');
        }
    }

    /**
     * Display names from the directory, keyed by address, when the project has bound
     * one. An unbound or refusing directory gives no names, and the list says so by
     * showing the party and the address instead. Nothing is guessed.
     *
     * @return array<string, string>
     */
    private function namesFromDirectory(Address $me): array
    {
        try {
            $names = [];

            foreach ($this->directory->reachableFrom($me) as $entry) {
                $names[$entry->address->toString()] = $entry->name;
            }

            return $names;
        } catch (MessagingRefused) {
            return [];
        }
    }

    /** The party a stored counterpart address belongs to, or null when it does not parse. */
    private function partyOf(string $address): ?string
    {
        try {
            return Address::parse($address)->party->value;
        } catch (\InvalidArgumentException) {
            return null;
        }
    }

    /** @return array<string, string> the latest message time per counterpart */
    private function lastActivityByPeer(Address $me): array
    {
        $me4 = $me->toString();
        $last = [];

        foreach ($this->messages->lastActivity($me) as $row) {
            $peer = $row['sender_id'] === $me4 ? (string) $row['receiver_id'] : (string) $row['sender_id'];
            $at   = (string) $row['last_at'];

            if (!isset($last[$peer]) || $at > $last[$peer]) {
                $last[$peer] = $at;
            }
        }

        return $last;
    }
}
