<?php

declare(strict_types=1);

namespace Plugins\SchoolMessaging\Application\Services;

use Plugins\SchoolMessaging\API\Contracts\SchoolMessagingContract;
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

/**
 * The published contract, implemented as a thin face over the two services.
 *
 * It holds no logic of its own: every rule lives in {@see MessagingService} or
 * {@see FinanceChatService}, so the contract cannot drift from either.
 */
final class SchoolMessagingService implements SchoolMessagingContract
{
    public function __construct(
        private readonly MessagingService $messaging,
        private readonly FinanceChatService $finance,
    ) {}

    public function send(SendMessageCommand $command): MessageView
    {
        return $this->messaging->send($command);
    }

    public function conversation(string $peer, int $limit = 200): ConversationView
    {
        return $this->messaging->conversation($peer, $limit);
    }

    public function markRead(string $peer): void
    {
        $this->messaging->markRead($peer);
    }

    public function unreadTotal(): int
    {
        return $this->messaging->unreadTotal();
    }

    public function threads(): ThreadListView
    {
        return $this->messaging->threads();
    }

    public function recipients(): RecipientsView
    {
        return $this->messaging->recipients();
    }

    public function notifyDirect(string $receiver): int
    {
        return $this->messaging->notifyDirect($receiver);
    }

    public function dataQuality(): array
    {
        return $this->messaging->dataQuality();
    }

    public function unlockFinance(#[\SensitiveParameter] string $pin): UnlockView
    {
        return $this->finance->unlock($pin);
    }

    public function generateFinanceReport(GenerateReportCommand $command): ReportView
    {
        return $this->finance->generateReport($command);
    }

    public function financeReport(string $reportId): ReportView
    {
        return $this->finance->report($reportId);
    }

    public function financeExpense(string $expenseId): ExpenseCardView
    {
        return $this->finance->expense($expenseId);
    }

    public function financeChatToken(string $origin, string $host): ChatTokenView
    {
        return $this->finance->chatToken($origin, $host);
    }

    public function postExpenseCard(string $expenseId, string $label): bool
    {
        return $this->finance->postExpenseCard($expenseId, $label);
    }

    public function markExpenseDecided(string $expenseId, ExpenseDecision $decision): bool
    {
        return $this->finance->markExpenseDecided($expenseId, $decision);
    }
}
