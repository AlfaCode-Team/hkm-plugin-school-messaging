<?php

declare(strict_types=1);

namespace Plugins\SchoolMessaging\Tests\Integration;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Plugins\SchoolMessaging\Domain\Finance\ReportId;
use Plugins\SchoolMessaging\Domain\Messaging\Body;
use Plugins\SchoolMessaging\Domain\Shared\Address;
use Plugins\SchoolMessaging\Tests\Support\MessagingHarness;

/**
 * Each data-quality check fires on ITS OWN row and on nothing else.
 *
 * The report is what a Direction reads to learn how much of the history cannot
 * be read as an address. A check that also fires on a clean row would send
 * someone to fix nothing, and a check that misses its row would send nobody.
 */
final class DataQualityTest extends TestCase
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

    private function legacyRow(string $sender, string $receiver): void
    {
        // A row as the legacy wrote it: bare ids, no prefix.
        $this->h->db->execute(
            'INSERT INTO messages (sender_id, receiver_id, body, created_at) VALUES (:s, :r, :b, :c)',
            ['s' => $sender, 'r' => $receiver, 'b' => 'ancien', 'c' => '2025-01-01 08:00:00'],
        );
    }

    #[Test]
    public function a_clean_database_reports_nothing_and_the_zeroes_are_omitted(): void
    {
        $this->h->messages->insert(Address::parse('T_12'), Address::parse('A_5'), Body::from('ok'), new \DateTimeImmutable());

        $this->assertSame([], $this->h->quality->report());
    }

    #[Test]
    public function a_bare_sender_fires_its_check_alone(): void
    {
        $this->legacyRow('12', 'A_5');

        $this->assertSame(['messages.expediteur_non_adresse' => 1], $this->h->quality->report());
    }

    #[Test]
    public function a_bare_receiver_fires_its_check_alone(): void
    {
        $this->legacyRow('T_12', '5');

        $this->assertSame(['messages.destinataire_non_adresse' => 1], $this->h->quality->report());
    }

    #[Test]
    public function a_bare_id_on_both_sides_is_counted_once_on_each(): void
    {
        $this->legacyRow('12', '5');

        $this->assertSame(
            ['messages.expediteur_non_adresse' => 1, 'messages.destinataire_non_adresse' => 1],
            $this->h->quality->report(),
        );
    }

    #[Test]
    public function an_unread_marker_with_no_message_behind_it_fires_its_check_alone(): void
    {
        $this->h->unread->mark(Address::parse('T_12'), Address::parse('A_5'));

        $this->assertSame(['marqueurs_non_lus.orphelins' => 1], $this->h->quality->report());
    }

    #[Test]
    public function a_marker_paired_with_a_message_is_not_an_orphan(): void
    {
        $this->h->messages->insert(Address::parse('T_12'), Address::parse('A_5'), Body::from('x'), new \DateTimeImmutable());
        $this->h->unread->mark(Address::parse('T_12'), Address::parse('A_5'));

        $this->assertSame([], $this->h->quality->report());
    }

    #[Test]
    public function a_snapshot_whose_id_is_not_in_report_form_fires_its_check_alone(): void
    {
        $this->h->reports->insert([
            'report_id' => 'FR-short', 'mode' => 'daily', 'date_from' => '2026-11-11', 'date_to' => '2026-11-11',
            'created_by_uid' => 'C_44', 'created_by_name' => 'x', 'totals_json' => '{}', 'snapshot' => '{}',
            'created_at' => '2026-11-11 09:00:00',
        ]);

        $this->assertSame(['rapports.identifiant_invalide' => 1], $this->h->quality->report());
    }

    #[Test]
    public function a_well_formed_report_id_is_not_flagged(): void
    {
        $this->h->reports->insert([
            'report_id' => ReportId::fresh()->value, 'mode' => 'daily', 'date_from' => '2026-11-11', 'date_to' => '2026-11-11',
            'created_by_uid' => 'C_44', 'created_by_name' => 'x', 'totals_json' => '{}', 'snapshot' => '{}',
            'created_at' => '2026-11-11 09:00:00',
        ]);

        $this->assertSame([], $this->h->quality->report());
    }

    #[Test]
    public function each_count_is_the_number_of_its_own_rows(): void
    {
        $this->legacyRow('12', 'A_5');
        $this->legacyRow('13', 'A_5');
        $this->legacyRow('14', 'A_5');

        $this->assertSame(['messages.expediteur_non_adresse' => 3], $this->h->quality->report());
    }
}
