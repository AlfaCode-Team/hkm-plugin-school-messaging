<?php

declare(strict_types=1);

namespace Plugins\SchoolMessaging\API\Contracts;

use Plugins\SchoolMessaging\API\DTO\ChatTokenView;
use Plugins\SchoolMessaging\API\DTO\ConversationView;
use Plugins\SchoolMessaging\API\DTO\ExpenseCardView;
use Plugins\SchoolMessaging\API\DTO\GenerateReportCommand;
use Plugins\SchoolMessaging\API\DTO\MessageView;
use Plugins\SchoolMessaging\API\DTO\RecipientsView;
use Plugins\SchoolMessaging\API\DTO\ReportView;
use Plugins\SchoolMessaging\API\DTO\SendMessageCommand;
use Plugins\SchoolMessaging\API\DTO\ThreadListView;
use Plugins\SchoolMessaging\API\DTO\UnlockView;
use Plugins\SchoolMessaging\API\Enums\ExpenseDecision;
use Plugins\SchoolMessaging\API\Exceptions\MessagingRefused;

/**
 * Published contract for `school.messaging`.
 *
 * Internal messaging between staff, teachers and families (the MySQL side of
 * the legacy `messages` table), the notification hook that follows a message,
 * and the finance chat between the comptable and the Direction, with its PIN
 * gate, report snapshots, and the dépense cards it posts.
 *
 * EVERY METHOD ACTS AS THE SIGNED-IN PARTICIPANT. None takes a sender, a
 * caller id, or a name from the request: the author is the kernel's `Identity`,
 * turned into an {@see \Plugins\SchoolMessaging\Domain\Shared\Author} in the
 * Provider. A method that accepted "who is sending" as an argument would let a
 * caller write as somebody else.
 *
 * Every refusal is a {@see MessagingRefused} carrying its HTTP status.
 *
 * @see docs/PORT.md for what is still not ported and why.
 */
interface SchoolMessagingContract
{
    /** Write a message to a reachable address. */
    public function send(SendMessageCommand $command): MessageView;

    /** The conversation with one peer, oldest first, at most `$limit` messages. */
    public function conversation(string $peer, int $limit = 200): ConversationView;

    /** Mark every unread message from `$peer` as read (the legacy's `clear_unread`). */
    public function markRead(string $peer): void;

    /** How many unread messages are addressed to the reader. */
    public function unreadTotal(): int;

    /**
     * The reader's conversations, newest first, with the unread count and the last
     * message time beside each counterpart. No message text. Needs no directory.
     */
    public function threads(): ThreadListView;

    /** Everyone the reader may write to, with unread counts and last-message times. */
    public function recipients(): RecipientsView;

    /**
     * Push a "new message" notice to a reachable direct recipient. Returns 1 when a
     * push was accepted, 0 when not (best effort — the message is already saved).
     */
    public function notifyDirect(string $receiver): int;

    /**
     * Counts of rows this module cannot read as addresses or cannot pair, keyed by a
     * French slug. Zeroes are omitted. Direction only.
     *
     * @return array<string, int>
     */
    public function dataQuality(): array;

    /** Open the finance chat's PIN gate for the reader. Wrong codes are counted. */
    public function unlockFinance(#[\SensitiveParameter] string $pin): UnlockView;

    /** Comptable only. Compute a period, store an immutable snapshot, return its id and totals. */
    public function generateFinanceReport(GenerateReportCommand $command): ReportView;

    /** Totals of one stored snapshot. The line lists are not returned here. */
    public function financeReport(string $reportId): ReportView;

    /** One dépense for its chat card. */
    public function financeExpense(string $expenseId): ExpenseCardView;

    /** A Firebase custom token for the reader, same-origin only. */
    public function financeChatToken(string $origin, string $host): ChatTokenView;

    /** Comptable only. Post a « demande de dépense » card into the finance chat. */
    public function postExpenseCard(string $expenseId, string $label): bool;

    /** Direction only. Stamp a dépense card with the decision. False when no card exists. */
    public function markExpenseDecided(string $expenseId, ExpenseDecision $decision): bool;
}
