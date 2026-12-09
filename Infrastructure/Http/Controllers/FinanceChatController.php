<?php

declare(strict_types=1);

namespace Plugins\SchoolMessaging\Infrastructure\Http\Controllers;

use AlfacodeTeam\PhpServicePlatform\Kernel\Http\Request;
use AlfacodeTeam\PhpServicePlatform\Kernel\Http\Response;
use Plugins\SchoolMessaging\API\Contracts\SchoolMessagingContract;
use Plugins\SchoolMessaging\API\DTO\GenerateReportCommand;
use Plugins\SchoolMessaging\API\Enums\ExpenseDecision;
use Plugins\SchoolMessaging\API\Enums\ReportMode;
use Plugins\SchoolMessaging\API\Exceptions\MessagingRefused;

/**
 * The finance chat. The PIN, the reports and the dépense cards, each one
 * request → contract → response.
 */
final class FinanceChatController
{
    public function __construct(private SchoolMessagingContract $messaging) {}

    public function unlock(Request $request): Response
    {
        try {
            return Response::json($this->messaging->unlockFinance((string) $request->input('pin', ''))->toArray());
        } catch (MessagingRefused $e) {
            return Response::json(['ok' => false, 'error' => $e->toArray()], $e->status);
        }
    }

    public function generateReport(Request $request): Response
    {
        try {
            $mode = ReportMode::tryFrom((string) $request->input('mode', ''));

            if ($mode === null) {
                return Response::json(['ok' => false, 'error' => ['code' => 'messaging.invalid', 'message' => 'Période invalide.']], 422);
            }

            return Response::json(['ok' => true] + $this->messaging->generateFinanceReport(new GenerateReportCommand(
                mode: $mode,
                from: $request->input('from') === null ? null : (string) $request->input('from'),
                to:   $request->input('to') === null ? null : (string) $request->input('to'),
            ))->toArray(), 201);
        } catch (MessagingRefused $e) {
            return Response::json(['ok' => false, 'error' => $e->toArray()], $e->status);
        }
    }

    public function report(Request $request, string $id): Response
    {
        try {
            return Response::json(['ok' => true, 'report' => $this->messaging->financeReport($id)->toArray()]);
        } catch (MessagingRefused $e) {
            return Response::json(['ok' => false, 'error' => $e->toArray()], $e->status);
        }
    }

    public function expense(Request $request, string $id): Response
    {
        try {
            return Response::json($this->messaging->financeExpense($id)->toArray());
        } catch (MessagingRefused $e) {
            return Response::json(['ok' => false, 'error' => $e->toArray()], $e->status);
        }
    }

    public function token(Request $request): Response
    {
        try {
            return Response::json($this->messaging->financeChatToken(
                (string) $request->header('Origin', ''),
                (string) $request->header('Host', ''),
            )->toArray())->withHeader('Cache-Control', 'no-store');
        } catch (MessagingRefused $e) {
            return Response::json(['ok' => false, 'error' => $e->toArray()], $e->status);
        }
    }

    public function postCard(Request $request, string $id): Response
    {
        try {
            return Response::json(['ok' => $this->messaging->postExpenseCard($id, (string) $request->input('label', ''))]);
        } catch (MessagingRefused $e) {
            return Response::json(['ok' => false, 'error' => $e->toArray()], $e->status);
        }
    }

    public function decide(Request $request, string $id): Response
    {
        try {
            $decision = ExpenseDecision::tryFrom((string) $request->input('decision', ''));

            if ($decision === null) {
                return Response::json(['ok' => false, 'error' => ['code' => 'messaging.invalid', 'message' => 'Décision invalide.']], 422);
            }

            return Response::json(['ok' => $this->messaging->markExpenseDecided($id, $decision)]);
        } catch (MessagingRefused $e) {
            return Response::json(['ok' => false, 'error' => $e->toArray()], $e->status);
        }
    }
}
