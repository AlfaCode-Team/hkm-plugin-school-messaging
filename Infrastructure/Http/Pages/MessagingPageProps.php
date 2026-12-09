<?php

declare(strict_types=1);

namespace Plugins\SchoolMessaging\Infrastructure\Http\Pages;

use Plugins\SchoolMessaging\API\Contracts\SchoolMessagingContract;
use Plugins\SchoolMessaging\API\Exceptions\MessagingRefused;

/**
 * Builds the props of the two messaging pages from the published contract.
 *
 * WHY THIS IS NOT INSIDE THE FLOW CONTROLLER. The controller's `render()` lives
 * in the Pageflow plugin, so a controller that composes its props inline cannot
 * be exercised here. The tests and the fixture dump run THIS code, so the page
 * receives exactly what the tests asserted on.
 *
 * ────────────────────────────────────────────────────────────────────────────
 * EVERY PAGE HAS A STATE, AND A REFUSAL IS A STATE, NOT A 500
 * ────────────────────────────────────────────────────────────────────────────
 *
 *   ok           the figures or the messages are below.
 *   unavailable  the project has not bound the directory (`school.people`), so
 *                the conversation cannot be opened. The message says which port.
 *   refused      the domain refused the request: a malformed address (422), an
 *                address the reader may not write to (403). The message is the
 *                one the domain wrote for the person at the screen.
 *
 * ────────────────────────────────────────────────────────────────────────────
 * WHAT A PAGE RECEIVES, AND WHAT IT DOES NOT
 * ────────────────────────────────────────────────────────────────────────────
 *
 * Props are serialized into the page object and sent to the browser, so the
 * LIST carries no message text at all: a counterpart's address, the kind of
 * party, the unread count and the time. Message bodies appear on the single
 * thread page, which somebody opened on purpose, and nowhere else.
 */
final readonly class MessagingPageProps
{
    public const PAGE_SIZE = 25;

    /** The conversation's length on first paint. The contract caps it at 500. */
    public const THREAD_LIMIT = 200;

    public function __construct(
        private SchoolMessagingContract $messaging,
    ) {}

    /**
     * The reader's conversations, one page of them, newest first.
     *
     * @return array<string, mixed>
     */
    public function threads(int $page, string $base): array
    {
        try {
            $all    = $this->messaging->threads()->threads;
            $unread = $this->messaging->unreadTotal();
        } catch (MessagingRefused $e) {
            return $this->refusal($e, ['base' => $base, 'threads' => [], 'unread_total' => 0]);
        }

        $total = count($all);
        $pages = max(1, (int) ceil($total / self::PAGE_SIZE));
        $page  = min(max(1, $page), $pages);

        $slice = array_slice($all, ($page - 1) * self::PAGE_SIZE, self::PAGE_SIZE);

        return [
            'state'        => 'ok',
            'base'         => $base,
            'unread_total' => $unread,
            'threads'      => array_map(
                // Narrowed key by key: no message text is in the thread list, and
                // none is read to build it.
                static fn (array $row): array => [
                    'address'         => $row['address'],
                    'party'           => $row['party'],
                    'name'            => $row['name'],
                    'unread'          => $row['unread'],
                    'last_message_at' => $row['last_message_at'],
                ],
                $slice,
            ),
            'page'         => $page,
            'per_page'     => self::PAGE_SIZE,
            'total'        => $total,
            'pages'        => $pages,
        ];
    }

    /**
     * One conversation, oldest first. The peer comes from the URL; a malformed
     * one is refused by the contract, not parsed here.
     *
     * @return array<string, mixed>
     */
    public function thread(string $peer, string $base): array
    {
        try {
            $view = $this->messaging->conversation($peer, self::THREAD_LIMIT)->toArray();
        } catch (MessagingRefused $e) {
            return $this->refusal($e, ['base' => $base, 'peer' => $peer]);
        }

        return [
            'state'    => 'ok',
            'base'     => $base,
            'peer'     => $view['peer'],
            'messages' => array_map(
                static fn (array $m): array => [
                    'id'      => $m['id'],
                    'type'    => $m['type'],
                    'text'    => $m['text'],
                    'sent_at' => $m['time_full'],
                ],
                $view['messages'],
            ),
        ];
    }

    /**
     * @param array<string, mixed> $base the keys the page still needs
     * @return array<string, mixed>
     */
    private function refusal(MessagingRefused $e, array $base): array
    {
        return $base + [
            'state'   => $e->status === 503 ? 'unavailable' : 'refused',
            'message' => $e->getMessage(),
        ];
    }
}
