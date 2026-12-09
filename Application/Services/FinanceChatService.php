<?php

declare(strict_types=1);

namespace Plugins\SchoolMessaging\Application\Services;

use AlfacodeTeam\PhpServicePlatform\Kernel\Exceptions\GatewayException;
use AlfacodeTeam\PhpServicePlatform\Kernel\Ports\ClockPort;
use Plugins\SchoolMessaging\API\DTO\ChatTokenView;
use Plugins\SchoolMessaging\API\DTO\ExpenseCardView;
use Plugins\SchoolMessaging\API\DTO\GenerateReportCommand;
use Plugins\SchoolMessaging\API\DTO\ReportView;
use Plugins\SchoolMessaging\API\DTO\UnlockView;
use Plugins\SchoolMessaging\API\Enums\ExpenseDecision;
use Plugins\SchoolMessaging\API\Enums\Party;
use Plugins\SchoolMessaging\API\Exceptions\MessagingRefused;
use Plugins\SchoolMessaging\Application\Contracts\FinanceLedger;
use Plugins\SchoolMessaging\Application\Contracts\ParticipantRoster;
use Plugins\SchoolMessaging\Application\Contracts\PinVerifier;
use Plugins\SchoolMessaging\Application\Support\FinanceParticipant;
use Plugins\SchoolMessaging\Application\Support\Refuse;
use Plugins\SchoolMessaging\Domain\Finance\ExpenseId;
use Plugins\SchoolMessaging\Domain\Finance\Pin;
use Plugins\SchoolMessaging\Domain\Finance\ReportId;
use Plugins\SchoolMessaging\Domain\Finance\ReportPeriod;
use Plugins\SchoolMessaging\Domain\Finance\ReportTotals;
use Plugins\SchoolMessaging\Domain\Finance\UnlockOutcome;
use Plugins\SchoolMessaging\Domain\Finance\UnlockPolicy;
use Plugins\SchoolMessaging\Domain\Finance\UnlockState;
use Plugins\SchoolMessaging\Domain\Shared\Author;
use Plugins\SchoolMessaging\Domain\Shared\SameOrigin;
use Plugins\SchoolMessaging\Infrastructure\Gateways\FirestoreChatGateway;
use Plugins\SchoolMessaging\Infrastructure\Persistence\ReportRepository;
use Plugins\SchoolMessaging\Infrastructure\Persistence\UnlockRepository;

/**
 * The finance chat between the comptable and the Direction: the PIN gate, the
 * immutable report snapshots, the dépense cards, and the custom token that
 * signs the browser in to the chat.
 *
 * ════════════════════════════════════════════════════════════════════════════
 * ONE RULE SHAPES THIS SERVICE
 * ════════════════════════════════════════════════════════════════════════════
 *
 * Every figure a participant sees comes from THIS module's own snapshot or from
 * the ledger port, and every endpoint that serves a figure first asks for the
 * PIN gate (`finance_chat/_common.php:92-97`). The gate is therefore enforced by
 * the service, not by a prompt in a browser.
 *
 * ════════════════════════════════════════════════════════════════════════════
 * KNOWN, AND NOT FIXED HERE
 * ════════════════════════════════════════════════════════════════════════════
 *
 * `chatToken()` does NOT require the PIN gate. The legacy does not either
 * (`token.php:24-25`), and the Firestore rules let a token holder read the
 * chat's TEXT without ever opening the PIN gate. That is a product decision with
 * a cost (a comptable would need to unlock before every chat session), and it
 * is reported in docs/PORT.md rather than changed silently.
 */
final class FinanceChatService
{
    public function __construct(
        private readonly ReportRepository $reports,
        private readonly UnlockRepository $unlocks,
        private readonly FinanceLedger $ledger,
        private readonly ParticipantRoster $roster,
        private readonly PinVerifier $pins,
        private readonly FirestoreChatGateway $chat,
        private readonly ClockPort $clock,
        private readonly Author $author,
    ) {}

    public function unlock(#[\SensitiveParameter] string $pin): UnlockView
    {
        $who   = $this->participant();
        $now   = $this->clock->now();
        $state = $this->unlocks->read($who->uid);

        $secondsLeft = UnlockPolicy::lockedFor($state, $now);

        if ($secondsLeft !== null) {
            throw MessagingRefused::locked(
                "Trop d'essais incorrects. Réessayez dans " . (int) ceil($secondsLeft / 60) . ' min.',
                $secondsLeft,
            );
        }

        if (!Pin::isWellFormed($pin)) {
            throw MessagingRefused::invalid('Code PIN invalide • exactement 5 chiffres requis.');
        }

        // An unavailable verifier throws here, BEFORE the counter moves: an
        // answer we did not get is not a failed attempt.
        $correct = $who->role === 'admin'
            ? $this->pins->verifyDirection($who->id, $pin)
            : $this->pins->verifyComptable($who->id, $pin);

        $attempt = UnlockPolicy::afterAttempt($state, $correct, $now);

        $this->unlocks->save($who->uid, $attempt->state);

        return match ($attempt->outcome) {
            UnlockOutcome::Unlocked => new UnlockView(
                $attempt->state->unlockedUntil?->format('Y-m-d H:i:s') ?? '',
            ),
            UnlockOutcome::LockedNow => throw MessagingRefused::locked(
                "Code PIN incorrect. Trop d'essais : réessayez dans " . (int) (UnlockPolicy::LOCK_SECONDS / 60) . ' min.',
                UnlockPolicy::LOCK_SECONDS,
            ),
            UnlockOutcome::Wrong => throw MessagingRefused::wrongPin(
                'Code PIN incorrect.' . ($attempt->state->failures >= UnlockPolicy::WARN_FROM_FAILURE
                    ? ' Encore ' . $attempt->remaining . ' essai(s).'
                    : ''),
            ),
        };
    }

    public function generateReport(GenerateReportCommand $command): ReportView
    {
        if (!$this->author->mayGenerateReport()) {
            throw MessagingRefused::notAllowed('Seul le comptable peut générer un rapport.');
        }

        $who = $this->participant();
        $now = $this->clock->now();
        $this->requireUnlocked($who, $now);

        $zone   = $this->ledger->timezone();
        $period = Refuse::invalid(fn (): ReportPeriod => ReportPeriod::resolve(
            $command->mode,
            $now->setTimezone($zone),
            $command->from,
            $command->to,
        ));

        $figures = $this->ledger->figures($period);
        $totals  = ReportTotals::of(
            $figures->collected,
            $figures->payroll,
            $figures->expensesGross,
            $figures->returned,
            $figures->pending,
        );

        $id     = ReportId::fresh();
        $schoolId = $this->ledger->schoolId();

        $snapshot = [
            'v'            => 1,
            'report_id'    => $id->value,
            'title'        => 'Rapport financier',
            'school'       => ['id' => $schoolId, 'name' => $this->ledger->schoolName()],
            'period'       => ['mode' => $period->mode->value, 'from' => $period->from, 'to' => $period->to, 'label' => $period->label()],
            'generated_at' => $now->setTimezone($zone)->format('Y-m-d H:i'),
            'generated_by' => ['uid' => $who->uid, 'name' => $who->name],
            'currency'     => 'USD',
            'totals'       => $totals->toArray(),
            'counts'       => [
                'payments' => count($figures->payments),
                'salaries' => count($figures->salaries),
                'expenses' => count($figures->expenses),
                'returns'  => count($figures->returns),
            ],
            'payments'     => $figures->payments,
            'salaries'     => $figures->salaries,
            'expenses'     => $figures->expenses,
            'returns'      => $figures->returns,
        ];

        $this->reports->insert([
            'report_id'       => $id->value,
            'mode'            => $period->mode->value,
            'date_from'       => $period->from,
            'date_to'         => $period->to,
            'created_by_uid'  => $who->uid,
            'created_by_name' => $who->name,
            'totals_json'     => json_encode($totals->toArray(), JSON_THROW_ON_ERROR),
            'snapshot'        => json_encode($snapshot, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            'created_at'      => $now->format('Y-m-d H:i:s'),
        ]);

        return new ReportView($id->value, 'Rapport financier', $period->label(), $totals->toArray());
    }

    public function report(string $rawId): ReportView
    {
        $who = $this->participant();
        $this->requireUnlocked($who, $this->clock->now());

        $id  = ReportId::parse($rawId) ?? throw MessagingRefused::notFound('Rapport introuvable.');
        $row = $this->reports->find($id) ?? throw MessagingRefused::notFound('Rapport introuvable.');

        $snapshot = json_decode((string) $row['snapshot'], true);

        if (!is_array($snapshot)) {
            throw MessagingRefused::notFound('Rapport introuvable.');
        }

        // Totals only. The line lists stay in the snapshot, for the PDF.
        return new ReportView(
            $id->value,
            (string) ($snapshot['title'] ?? 'Rapport financier'),
            (string) ($snapshot['period']['label'] ?? ''),
            is_array($snapshot['totals'] ?? null) ? $snapshot['totals'] : [],
        );
    }

    public function expense(string $rawId): ExpenseCardView
    {
        $who = $this->participant();
        $this->requireUnlocked($who, $this->clock->now());

        $id     = ExpenseId::parse($rawId) ?? throw MessagingRefused::notFound('Dépense introuvable.');
        $record = $this->ledger->expense($id) ?? throw MessagingRefused::notFound('Dépense introuvable ou supprimée.');

        return new ExpenseCardView($record->toArray());
    }

    public function chatToken(string $origin, string $host): ChatTokenView
    {
        $who = $this->participant();

        if (!SameOrigin::allows($origin, $host)) {
            throw MessagingRefused::notAllowed('Origine refusée.');
        }

        $schoolId = $this->ledger->schoolId();
        $token    = $this->chat->customToken($who->uid, $who->role, $schoolId);

        return new ChatTokenView(
            $token,
            ['uid' => $who->uid, 'role' => $who->role, 'name' => $who->name],
            $this->counterpartOf($who),
            $schoolId,
        );
    }

    public function postExpenseCard(string $rawExpenseId, string $label): bool
    {
        if (!$this->author->mayPostExpenseCard()) {
            throw MessagingRefused::notAllowed('Seul le comptable peut créer une demande de dépense.');
        }

        $id  = ExpenseId::parse($rawExpenseId) ?? throw MessagingRefused::invalid('Identifiant de dépense invalide.');
        $who = $this->participant();

        try {
            $this->chat->postExpenseCard($this->ledger->schoolId(), $id->value, $label, $who->uid, $who->name);

            return true;
        } catch (GatewayException) {
            // Best effort: the dépense is saved and still reaches « Dépenses à
            // approuver » (`_firestore.php:17-19`). The caller learns it failed.
            return false;
        }
    }

    public function markExpenseDecided(string $rawExpenseId, ExpenseDecision $decision): bool
    {
        if ($this->author->party !== Party::Admin) {
            throw MessagingRefused::notAllowed('Seule la Direction décide d’une dépense.');
        }

        $id  = ExpenseId::parse($rawExpenseId) ?? throw MessagingRefused::invalid('Identifiant de dépense invalide.');
        $who = $this->participant();

        try {
            return $this->chat->stampDecision(
                $this->ledger->schoolId(),
                $id->value,
                $decision->value,
                $who->name,
                $this->clock->now(),
            );
        } catch (GatewayException) {
            return false;
        }
    }

    /**
     * The reader as a finance participant, or a refusal. The comptable is
     * checked against the roster EVERY time (`_common.php:54-65`), so a demoted
     * one loses access on the next call.
     */
    private function participant(): FinanceParticipant
    {
        if (!$this->author->mayUseFinance()) {
            throw MessagingRefused::notAllowed('Accès réservé au comptable et à la Direction.');
        }

        if ($this->author->party === Party::Admin) {
            return new FinanceParticipant(
                'admin',
                $this->author->id,
                $this->author->address()->toString(),
                $this->ledger->schoolName() !== '' ? $this->ledger->schoolName() : 'Direction',
            );
        }

        $name = $this->roster->activeComptable($this->author->id);

        if ($name === null) {
            throw MessagingRefused::notAllowed('Accès réservé au comptable et à la Direction.');
        }

        return new FinanceParticipant('comptable', $this->author->id, $this->author->address()->toString(), $name);
    }

    private function requireUnlocked(FinanceParticipant $who, \DateTimeImmutable $now): void
    {
        if (!UnlockPolicy::isUnlocked($this->unlocks->read($who->uid), $now)) {
            throw MessagingRefused::authorisationRequired(
                'Autorisation requise : rouvrez la messagerie avec votre code PIN.',
            );
        }
    }

    /** @return array{uid: string, role: string, name: string}|null */
    private function counterpartOf(FinanceParticipant $who): ?array
    {
        if ($who->role === 'admin') {
            $latest = $this->roster->latestActiveComptable();

            return $latest === null ? null : [
                'uid'  => 'C_' . $latest['staff_id'],
                'role' => 'comptable',
                'name' => $latest['name'],
            ];
        }

        return [
            'uid'  => 'A_' . $this->ledger->schoolId(),
            'role' => 'admin',
            'name' => $this->ledger->schoolName() !== '' ? $this->ledger->schoolName() : 'Direction',
        ];
    }
}
