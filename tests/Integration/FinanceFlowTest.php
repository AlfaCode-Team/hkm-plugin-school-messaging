<?php

declare(strict_types=1);

namespace Plugins\SchoolMessaging\Tests\Integration;

use AlfacodeTeam\PhpServicePlatform\Kernel\Exceptions\GatewayException;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Plugins\SchoolMessaging\API\DTO\GenerateReportCommand;
use Plugins\SchoolMessaging\API\Enums\ExpenseDecision;
use Plugins\SchoolMessaging\API\Enums\Party;
use Plugins\SchoolMessaging\API\Enums\ReportMode;
use Plugins\SchoolMessaging\API\Exceptions\MessagingRefused;
use Plugins\SchoolMessaging\Application\Contracts\ExpenseRecord;
use Plugins\SchoolMessaging\Application\Contracts\LedgerFigures;
use Plugins\SchoolMessaging\Domain\Finance\Cents;
use Plugins\SchoolMessaging\Tests\Support\MessagingHarness;

/**
 * The finance chat: the PIN gate, the report snapshots, the dépense cards, and
 * the token that signs the browser in. Each test drives the real service over the
 * real database; the ledger, the PIN codes and the vendor are the only fakes.
 */
final class FinanceFlowTest extends TestCase
{
    private MessagingHarness $h;

    protected function setUp(): void
    {
        $this->h = new MessagingHarness();
    }

    protected function tearDown(): void
    {
        $this->h->discard();
    }

    private function comptable(): \Plugins\SchoolMessaging\API\Contracts\SchoolMessagingContract
    {
        return $this->h->contract(MessagingHarness::author(Party::Comptable, MessagingHarness::COMPTABLE));
    }

    private function direction(): \Plugins\SchoolMessaging\API\Contracts\SchoolMessagingContract
    {
        return $this->h->contract(MessagingHarness::author(Party::Admin, MessagingHarness::SCHOOL));
    }

    /** Unlock as the comptable, the way the widget does. */
    private function unlockedComptable(): \Plugins\SchoolMessaging\API\Contracts\SchoolMessagingContract
    {
        $this->comptable()->unlockFinance($this->h->pins->comptablePin);

        return $this->comptable();
    }

    // ──────────────────────────────────────────────────────────────────────
    // THE PIN GATE
    // ──────────────────────────────────────────────────────────────────────

    #[Test]
    public function wrong_codes_are_401_and_name_the_remaining_attempts_only_from_the_third_miss(): void
    {
        $messages = [];

        for ($i = 1; $i <= 4; $i++) {
            try {
                $this->comptable()->unlockFinance('00000');
                $this->fail('expected a refusal');
            } catch (MessagingRefused $e) {
                $this->assertSame(401, $e->status, "miss {$i}");
                $messages[] = $e->getMessage();
            }
        }

        $this->assertSame('Code PIN incorrect.', $messages[0]);
        $this->assertSame('Code PIN incorrect.', $messages[1]);
        $this->assertStringEndsWith('Encore 2 essai(s).', $messages[2]);
        $this->assertStringEndsWith('Encore 1 essai(s).', $messages[3]);
    }

    #[Test]
    public function the_fifth_miss_locks_for_five_minutes_and_a_locked_participant_is_not_checked(): void
    {
        for ($i = 0; $i < 4; $i++) {
            $this->refused(fn () => $this->comptable()->unlockFinance('00000'));
        }

        $locking = $this->refused(fn () => $this->comptable()->unlockFinance('00000'));
        $this->assertSame(429, $locking->status);
        $this->assertSame(300, $locking->context['retry_after_seconds']);

        $callsBefore = $this->h->pins->calls;
        $locked = $this->refused(fn () => $this->comptable()->unlockFinance($this->h->pins->comptablePin));

        $this->assertSame(429, $locked->status, 'even the RIGHT code is refused while locked');
        $this->assertSame($callsBefore, $this->h->pins->calls, 'a locked participant is never checked');
    }

    #[Test]
    public function the_lock_lifts_at_five_minutes_and_the_counter_starts_again_from_zero(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->refused(fn () => $this->comptable()->unlockFinance('00000'));
        }

        $this->h->clock->setTo('2026-11-11 09:05:00');

        $view = $this->comptable()->unlockFinance($this->h->pins->comptablePin);

        $this->assertSame('2026-11-11 17:05:00', $view->toArray()['unlocked_until'], 'eight hours from 09:05 UTC is 17:05 UTC');
        $this->assertSame(0, $this->h->rows('finance_chat_unlocks')[0]['failures']);
    }

    #[Test]
    public function a_right_code_opens_the_window_and_the_window_is_stored(): void
    {
        $this->comptable()->unlockFinance($this->h->pins->comptablePin);

        $row = $this->h->rows('finance_chat_unlocks')[0];

        $this->assertSame('C_44', $row['participant_uid']);
        $this->assertSame('2026-11-11 17:00:00', $row['unlocked_until']);
        $this->assertNull($row['locked_until']);
    }

    #[Test]
    public function a_malformed_code_is_422_and_never_reaches_the_verifier(): void
    {
        $e = $this->refused(fn () => $this->comptable()->unlockFinance('12a4'));

        $this->assertSame(422, $e->status);
        $this->assertSame(0, $this->h->pins->calls);
        $this->assertStringNotContainsString('12a4', $e->getMessage());
    }

    #[Test]
    public function an_unanswering_verifier_is_503_and_the_counter_does_not_move(): void
    {
        $this->h->pins->refuse = true;

        $e = $this->refused(fn () => $this->comptable()->unlockFinance('11111'));

        $this->assertSame(503, $e->status);
        $this->assertSame([], $this->h->rows('finance_chat_unlocks'), 'an answer we did not get is not a failed attempt');
    }

    #[Test]
    public function the_direction_is_checked_against_its_own_code_and_a_comptable_against_hers(): void
    {
        $this->direction()->unlockFinance($this->h->pins->directionPin);
        $this->assertSame(1, $this->h->count('finance_chat_unlocks'));

        $e = $this->refused(fn () => $this->comptable()->unlockFinance($this->h->pins->directionPin));
        $this->assertSame(401, $e->status, 'the Direction\'s code does not open the comptable\'s door');
    }

    #[Test]
    public function a_teacher_or_a_family_is_refused_the_finance_chat_outright(): void
    {
        $teacher = $this->h->contract(MessagingHarness::author(Party::Teacher, MessagingHarness::TEACHER));
        $family  = $this->h->contract(MessagingHarness::author(Party::Family, MessagingHarness::FAMILY));

        foreach ([$teacher, $family] as $who) {
            $this->assertSame(403, $this->refused(fn () => $who->unlockFinance('12345'))->status);
            $this->assertSame(403, $this->refused(fn () => $who->financeChatToken('', 'school.test'))->status);
        }

        $this->assertSame(0, $this->h->pins->calls, 'no code was ever checked for them');
    }

    #[Test]
    public function a_demoted_comptable_loses_the_finance_chat_at_the_next_call(): void
    {
        $this->unlockedComptable();
        $this->h->roster->comptables = [];

        $this->assertSame(403, $this->refused(fn () => $this->comptable()->financeChatToken('', 'school.test'))->status);
    }

    // ──────────────────────────────────────────────────────────────────────
    // REPORTS
    // ──────────────────────────────────────────────────────────────────────

    #[Test]
    public function only_the_comptable_generates_and_the_direction_is_told_so(): void
    {
        $this->direction()->unlockFinance($this->h->pins->directionPin);

        $e = $this->refused(fn () => $this->direction()->generateFinanceReport(new GenerateReportCommand(ReportMode::Daily)));

        $this->assertSame(403, $e->status);
        $this->assertSame('Seul le comptable peut générer un rapport.', $e->getMessage());
        $this->assertSame(0, $this->h->count('finance_chat_reports'));
    }

    #[Test]
    public function generating_without_the_gate_open_is_403_with_the_locked_flag(): void
    {
        $e = $this->refused(fn () => $this->comptable()->generateFinanceReport(new GenerateReportCommand(ReportMode::Daily)));

        $this->assertSame(403, $e->status);
        $this->assertSame(['locked' => true], $e->context);
        $this->assertSame(0, $this->h->ledger->figuresCalls, 'no figure is computed for a locked session');
    }

    #[Test]
    public function a_report_is_stored_as_a_snapshot_with_exact_integer_totals(): void
    {
        $this->unlockedComptable();

        $view = $this->comptable()->generateFinanceReport(new GenerateReportCommand(ReportMode::Weekly))->toArray();

        // collected 10000 − payroll 4000 − (gross 3000 − returned 500) = solde 3500
        $this->assertSame(3500, $view['totals']['solde']);
        $this->assertSame(2500, $view['totals']['expenses_net']);
        $this->assertSame(250, $view['totals']['pending'], 'pending is shown, never deducted');
        $this->assertSame('Hebdomadaire · 9 nov. 2026 → 11 nov. 2026', $view['period_label']);
        $this->assertMatchesRegularExpression('/^FR[0-9a-f]{20}$/', $view['report_id']);

        $row = $this->h->rows('finance_chat_reports')[0];
        $this->assertSame($view['report_id'], $row['report_id']);
        $this->assertSame('2026-11-09', $row['date_from']);
        $this->assertSame('C_44', $row['created_by_uid']);

        $snapshot = json_decode((string) $row['snapshot'], true, flags: JSON_THROW_ON_ERROR);
        $this->assertArrayHasKey('payments', $snapshot, 'the snapshot keeps the lines for the PDF');
        $this->assertSame(3500, $snapshot['totals']['solde']);
    }

    #[Test]
    public function the_day_is_the_school_s_day_not_the_servers(): void
    {
        // 23:30 UTC on the 10th is 00:30 on the 11th in Kinshasa (UTC+1).
        $this->h->clock->setTo('2026-11-10 23:30:00');
        $this->unlockedComptable();

        $this->comptable()->generateFinanceReport(new GenerateReportCommand(ReportMode::Daily));

        $this->assertSame('2026-11-11', $this->h->ledger->lastPeriod?->from);
    }

    #[Test]
    public function a_custom_period_is_validated_and_a_long_one_refused(): void
    {
        $this->unlockedComptable();

        $bad = $this->refused(fn () => $this->comptable()->generateFinanceReport(
            new GenerateReportCommand(ReportMode::Custom, '2026-02-30', '2026-03-01'),
        ));
        $this->assertSame(422, $bad->status);

        $long = $this->refused(fn () => $this->comptable()->generateFinanceReport(
            new GenerateReportCommand(ReportMode::Custom, '2025-01-01', '2026-11-11'),
        ));
        $this->assertSame(422, $long->status);
        $this->assertStringContainsString('366', $long->getMessage());
        $this->assertSame(0, $this->h->count('finance_chat_reports'));
    }

    #[Test]
    public function a_stored_report_is_read_back_as_totals_only(): void
    {
        $this->unlockedComptable();
        $id = $this->comptable()->generateFinanceReport(new GenerateReportCommand(ReportMode::Daily))->reportId;

        $this->direction()->unlockFinance($this->h->pins->directionPin);

        $view = $this->direction()->financeReport($id)->toArray();

        $this->assertSame(3500, $view['totals']['solde']);
        $this->assertArrayNotHasKey('payments', $view, 'the totals view carries no line list');
        $this->assertArrayNotHasKey('expenses', $view);
    }

    #[Test]
    public function a_stored_snapshot_that_no_longer_reads_is_404_not_a_partial_report(): void
    {
        $this->unlockedComptable();
        $id = $this->comptable()->generateFinanceReport(new GenerateReportCommand(ReportMode::Daily))->reportId;

        $this->h->db->execute('UPDATE finance_chat_reports SET snapshot = :s WHERE report_id = :r', ['s' => 'not json', 'r' => $id]);

        $this->assertSame(404, $this->refused(fn () => $this->comptable()->financeReport($id))->status);
    }

    #[Test]
    public function a_school_with_no_name_is_the_direction_as_the_legacy_calls_it(): void
    {
        $this->h->ledger->schoolName = '';
        $this->direction()->unlockFinance($this->h->pins->directionPin);

        $this->assertSame('Direction', $this->direction()->financeChatToken('', 'school.test')->toArray()['me']['name']);
        $this->assertSame('Direction', $this->comptable()->financeChatToken('', 'school.test')->toArray()['peer']['name']);
    }

    #[Test]
    public function an_unknown_or_malformed_report_id_is_404(): void
    {
        $this->unlockedComptable();

        $this->assertSame(404, $this->refused(fn () => $this->comptable()->financeReport('FR' . str_repeat('0', 20)))->status);
        $this->assertSame(404, $this->refused(fn () => $this->comptable()->financeReport('../../etc'))->status);
    }

    #[Test]
    public function a_snapshot_cannot_be_stored_twice_under_one_id_the_database_refuses_it(): void
    {
        $this->unlockedComptable();
        $id = $this->comptable()->generateFinanceReport(new GenerateReportCommand(ReportMode::Daily))->reportId;
        $row = $this->h->rows('finance_chat_reports')[0];

        $this->expectException(\PDOException::class);

        $this->h->db->execute(
            'INSERT INTO finance_chat_reports (report_id, mode, date_from, date_to, created_by_uid, created_by_name, totals_json, snapshot, created_at) '
            . 'VALUES (:r, :m, :f, :t, :u, :n, :tj, :s, :c)',
            [
                'r' => $id, 'm' => 'daily', 'f' => $row['date_from'], 't' => $row['date_to'],
                'u' => 'C_44', 'n' => 'x', 'tj' => '{}', 's' => '{}', 'c' => '2026-11-11 09:00:00',
            ],
        );
    }

    // ──────────────────────────────────────────────────────────────────────
    // DÉPENSES
    // ──────────────────────────────────────────────────────────────────────

    #[Test]
    public function a_dépense_card_is_read_through_the_ledger_once_the_gate_is_open(): void
    {
        $this->unlockedComptable();
        $this->h->ledger->expenses['EXP0123456789AB'] = new ExpenseRecord('EXP0123456789AB', ['label' => 'Craie', 'amount' => 2500, 'currency' => 'USD']);

        $card = $this->comptable()->financeExpense('EXP0123456789AB')->toArray();

        $this->assertTrue($card['ok']);
        $this->assertSame('Craie', $card['expense']['label']);
        $this->assertSame('EXP0123456789AB', $card['expense']['expense_id']);
    }

    #[Test]
    public function a_missing_or_malformed_dépense_is_404_and_a_locked_read_is_403(): void
    {
        $this->assertSame(403, $this->refused(fn () => $this->comptable()->financeExpense('EXP0123456789AB'))->status);

        $this->unlockedComptable();
        $this->assertSame(404, $this->refused(fn () => $this->comptable()->financeExpense('EXP0123456789AB'))->status);
        $this->assertSame(404, $this->refused(fn () => $this->comptable()->financeExpense('nope'))->status);
    }

    #[Test]
    public function only_the_comptable_posts_a_card_and_only_the_direction_decides_one(): void
    {
        $this->assertSame(403, $this->refused(fn () => $this->direction()->postExpenseCard('EXP0123456789AB', 'x'))->status);
        $this->assertSame(403, $this->refused(fn () => $this->comptable()->markExpenseDecided('EXP0123456789AB', ExpenseDecision::Approved))->status);
        $this->assertSame([], $this->h->http->sent);
    }

    #[Test]
    public function a_posted_card_is_two_vendor_calls_the_token_exchange_and_the_document(): void
    {
        $this->h->http->queue(200, '{"access_token":"ya29.test-token"}');
        $this->h->http->queue(200, '{}');

        $this->assertTrue($this->comptable()->postExpenseCard('EXP0123456789AB', 'Craie et règle'));

        $sent = $this->h->http->sent;
        $this->assertCount(2, $sent);

        $this->assertSame('POST', $sent[0]['method']);
        $this->assertSame('https://oauth2.googleapis.com/token', $sent[0]['url']);
        $this->assertSame('urn:ietf:params:oauth:grant-type:jwt-bearer', $sent[0]['options']['form']['grant_type']);
        $this->assertSame(3, count(explode('.', $sent[0]['options']['form']['assertion'])), 'the assertion is a three-part JWT');

        $this->assertSame('POST', $sent[1]['method']);
        $this->assertSame(
            'https://firestore.googleapis.com/v1/projects/demo-project/databases/(default)/documents/finance_chats/5/messages?documentId=exp_EXP0123456789AB',
            $sent[1]['url'],
        );
        $this->assertSame('Bearer ya29.test-token', $sent[1]['options']['headers']['Authorization']);

        $fields = $sent[1]['options']['json']['fields'];
        $this->assertSame('expense', $fields['type']['stringValue']);
        $this->assertSame('C_44', $fields['sender_uid']['stringValue']);
        $this->assertSame('comptable', $fields['sender_role']['stringValue']);
        $this->assertSame(['C_44'], array_column($fields['seen_by']['arrayValue']['values'], 'stringValue'));
        $this->assertSame('Craie et règle', $fields['expense']['mapValue']['fields']['label']['stringValue']);
    }

    #[Test]
    public function the_card_time_is_sent_in_utc_whatever_the_school_zone(): void
    {
        // 10:00 in Kinshasa (UTC+1) is 09:00 UTC. Firestore's timestampValue carries a
        // Z, so a local time sent with that Z would be an hour wrong on every card.
        $gateway = new \Plugins\SchoolMessaging\Infrastructure\Gateways\FirestoreChatGateway(
            $this->h->http,
            $this->h->signer,
            new \Plugins\SchoolMessaging\Tests\Support\ZonedClock('2026-11-11 10:00:00', 'Africa/Kinshasa'),
        );

        $this->h->http->queue(200, '{"access_token":"ya29.x"}');
        $this->h->http->queue(200, '{}');

        $gateway->postExpenseCard('5', 'EXP0123456789AB', 'x', 'C_44', 'Awa');

        $time = $this->h->http->sent[1]['options']['json']['fields']['time']['timestampValue'];

        $this->assertSame('2026-11-11T09:00:00.000000Z', $time);
    }

    #[Test]
    public function a_vendor_failure_on_the_card_answers_false_and_its_body_stays_out_of_the_answer(): void
    {
        $sentinel = 'SENTINEL-FIELD-VALUE-' . bin2hex(random_bytes(4));
        $this->h->http->queue(200, '{"access_token":"ya29.x"}');
        $this->h->http->queue(500, json_encode(['error' => ['message' => $sentinel]], JSON_THROW_ON_ERROR));

        $result = $this->comptable()->postExpenseCard('EXP0123456789AB', 'x');

        $this->assertFalse($result, 'a failed card is reported as not posted; the dépense itself is saved elsewhere');
    }

    #[Test]
    public function the_gateway_throws_with_the_status_and_never_with_the_body(): void
    {
        $sentinel = 'SENTINEL-BODY-' . bin2hex(random_bytes(4));
        $this->h->http->queue(200, '{"access_token":"ya29.x"}');
        $this->h->http->queue(500, $sentinel);

        try {
            $this->h->gateway()->postExpenseCard('5', 'EXP0123456789AB', 'label', 'C_44', 'Awa');
            $this->fail('expected a GatewayException');
        } catch (GatewayException $e) {
            $this->assertSame(['status' => 500], $e->context);
            $this->assertStringNotContainsString($sentinel, $e->getMessage());
            $this->assertStringNotContainsString($sentinel, var_export($e->context, true));
        }
    }

    #[Test]
    public function a_refused_token_exchange_is_a_gateway_failure_not_a_token(): void
    {
        $this->h->http->queue(401, '{"error":"invalid_grant"}');

        $this->assertFalse($this->comptable()->postExpenseCard('EXP0123456789AB', 'x'));
        $this->assertCount(1, $this->h->http->sent, 'no document is attempted without a token');
    }

    #[Test]
    public function an_unbound_http_client_is_503_not_a_silent_skip(): void
    {
        $gateway = $this->h->gateway(bound: false);

        try {
            $gateway->postExpenseCard('5', 'EXP0123456789AB', 'x', 'C_44', 'Awa');
            $this->fail('expected a refusal');
        } catch (MessagingRefused $e) {
            $this->assertSame(503, $e->status);
        }

        $this->assertSame([], $this->h->http->sent);
    }

    #[Test]
    public function a_decision_is_stamped_on_an_existing_card_with_the_update_mask_and_the_existence_guard(): void
    {
        $this->h->http->queue(200, '{"access_token":"ya29.x"}');
        $this->h->http->queue(200, '{}');

        $this->assertTrue($this->direction()->markExpenseDecided('EXP0123456789AB', ExpenseDecision::Declined));

        $url = $this->h->http->sent[1]['url'];
        $this->assertStringContainsString('/messages/exp_EXP0123456789AB?', $url);
        $this->assertStringContainsString('updateMask.fieldPaths=decision&currentDocument.exists=true', $url);

        $decision = $this->h->http->sent[1]['options']['json']['fields']['decision']['mapValue']['fields'];
        $this->assertSame('declined', $decision['status']['stringValue']);
    }

    #[Test]
    public function the_gateway_answers_a_missing_card_as_false_and_a_server_error_as_an_exception(): void
    {
        // Measured at the gateway, because the service swallows GatewayException:
        // at service level a 404 read as an error would look identical.
        $gateway = $this->h->gateway();

        $this->h->http->queue(200, '{"access_token":"ya29.x"}');
        $this->h->http->queue(404, '{}');
        $this->assertFalse($gateway->stampDecision('5', 'EXP0123456789AB', 'approved', 'Direction', new \DateTimeImmutable('2026-11-11 09:00:00')));

        $this->h->http->queue(200, '{"access_token":"ya29.x"}');
        $this->h->http->queue(500, '{}');
        $this->expectException(GatewayException::class);
        $gateway->stampDecision('5', 'EXP0123456789AB', 'approved', 'Direction', new \DateTimeImmutable('2026-11-11 09:00:00'));
    }

    #[Test]
    public function a_dépense_recorded_before_the_feature_has_no_card_and_that_is_not_an_error(): void
    {
        $this->h->http->queue(200, '{"access_token":"ya29.x"}');
        $this->h->http->queue(404, '{}');

        $this->assertFalse($this->direction()->markExpenseDecided('EXP0123456789AB', ExpenseDecision::Approved));
    }

    // ──────────────────────────────────────────────────────────────────────
    // THE TOKEN
    // ──────────────────────────────────────────────────────────────────────

    #[Test]
    public function a_token_from_another_origin_is_refused_and_one_from_the_same_host_is_minted(): void
    {
        $this->assertSame(403, $this->refused(fn () => $this->direction()->financeChatToken('https://evil.test', 'school.test'))->status);

        $view = $this->direction()->financeChatToken('https://school.test', 'school.test')->toArray();
        $this->assertSame('A_5', $view['me']['uid']);
    }

    #[Test]
    public function the_token_is_a_signed_rs256_jwt_with_the_claims_the_rules_read(): void
    {
        $view = $this->comptable()->financeChatToken('', 'school.test')->toArray();

        [$h64, $p64, $s64] = explode('.', $view['token']);
        $payload = json_decode(self::unb64($p64), true, flags: JSON_THROW_ON_ERROR);

        $this->assertSame(['alg' => 'RS256', 'typ' => 'JWT'], json_decode(self::unb64($h64), true));
        $this->assertSame(1, openssl_verify($h64 . '.' . $p64, self::unb64($s64), $this->h->signer->publicPem, OPENSSL_ALGO_SHA256));

        $this->assertSame('C_44', $payload['uid']);
        $this->assertSame('svc@demo-project.iam.gserviceaccount.com', $payload['iss']);
        $this->assertSame('https://identitytoolkit.googleapis.com/google.identity.identitytoolkit.v1.IdentityToolkit', $payload['aud']);
        $this->assertSame(['role' => 'comptable', 'school_id' => '5', 'fc' => 1], $payload['claims']);
        $this->assertSame(3600, $payload['exp'] - $payload['iat']);
    }

    #[Test]
    public function the_peer_of_each_side_is_the_other_side(): void
    {
        $fromComptable = $this->comptable()->financeChatToken('', 'school.test')->toArray();
        $this->assertSame('A_5', $fromComptable['peer']['uid']);

        $fromDirection = $this->direction()->financeChatToken('', 'school.test')->toArray();
        $this->assertSame('C_44', $fromDirection['peer']['uid']);
        $this->assertSame('Awa Comptable', $fromDirection['peer']['name']);
    }

    #[Test]
    public function an_unbound_signer_is_503_with_the_legacys_own_words(): void
    {
        $gateway = new \Plugins\SchoolMessaging\Infrastructure\Gateways\FirestoreChatGateway(
            $this->h->http,
            new \Plugins\SchoolMessaging\Infrastructure\Defaults\UnwiredFirebaseSigner(),
            $this->h->clock,
        );

        try {
            $gateway->customToken('C_44', 'comptable', '5');
            $this->fail('expected a refusal');
        } catch (MessagingRefused $e) {
            $this->assertSame(503, $e->status);
            $this->assertStringContainsString('configuration Firebase manquante', $e->getMessage());
        }
    }

    // ──────────────────────────────────────────────────────────────────────
    // HELPERS
    // ──────────────────────────────────────────────────────────────────────

    /** @return MessagingRefused the refusal, failing the test if there is none */
    private function refused(callable $call): MessagingRefused
    {
        try {
            $call();
        } catch (MessagingRefused $e) {
            return $e;
        }

        $this->fail('expected a MessagingRefused');
    }

    private static function unb64(string $text): string
    {
        return (string) base64_decode(strtr($text, '-_', '+/') . str_repeat('=', (4 - strlen($text) % 4) % 4));
    }
}
