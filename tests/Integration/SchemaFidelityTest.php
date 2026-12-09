<?php

declare(strict_types=1);

namespace Plugins\SchoolMessaging\Tests\Integration;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Plugins\SchoolMessaging\API\Enums\Party;
use Plugins\SchoolMessaging\Domain\Finance\ReportId;
use Plugins\SchoolMessaging\Domain\Finance\UnlockState;
use Plugins\SchoolMessaging\Domain\Messaging\Body;
use Plugins\SchoolMessaging\Domain\Shared\Address;
use Plugins\SchoolMessaging\Tests\Support\MessagingHarness;
use Plugins\SchoolMessaging\Tests\Support\PhpSource;

/**
 * EVERY REPOSITORY METHOD, EXECUTED AGAINST THE REAL SCHEMA.
 *
 * The migrations are applied to a real SQLite file. A column that does not
 * exist, a NOT NULL with no value, a unique index that is missing so a duplicate
 * silently inserts — each is a failure here and an invisible one in a fake.
 */
final class SchemaFidelityTest extends TestCase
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

    /** @return array<string, array<string, array{type: string, notnull: int, pk: int}>> */
    private function schema(string $table): array
    {
        $out = [];

        foreach ($this->h->db->query('PRAGMA table_info(' . $table . ')') as $col) {
            $out[(string) $col['name']] = [
                'type'    => strtoupper((string) $col['type']),
                'notnull' => (int) $col['notnull'],
                'pk'      => (int) $col['pk'],
            ];
        }

        return $out;
    }

    /** @return array<string, bool> index name => unique */
    private function indexes(string $table): array
    {
        $out = [];

        foreach ($this->h->db->query('PRAGMA index_list(' . $table . ')') as $ix) {
            $out[(string) $ix['name']] = (int) $ix['unique'] === 1;
        }

        return $out;
    }

    // ──────────────────────────────────────────────────────────────────────
    // THE DECLARED SHAPE
    // ──────────────────────────────────────────────────────────────────────

    #[Test]
    public function the_messages_table_has_exactly_the_columns_the_port_uses(): void
    {
        $this->assertSame(
            ['id', 'sender_id', 'receiver_id', 'body', 'created_at'],
            array_keys($this->schema('messages')),
        );
    }

    #[Test]
    public function the_unread_marker_has_exactly_the_columns_the_port_uses_and_no_timestamp(): void
    {
        $this->assertSame(['id', 'sender_id', 'receiver_id'], array_keys($this->schema('mssg_meta')));
    }

    #[Test]
    public function the_report_snapshot_table_has_no_school_column(): void
    {
        $this->assertSame(
            ['id', 'report_id', 'mode', 'date_from', 'date_to', 'created_by_uid', 'created_by_name', 'totals_json', 'snapshot', 'created_at'],
            array_keys($this->schema('finance_chat_reports')),
        );
    }

    #[Test]
    public function the_pin_gate_table_is_keyed_by_participant_and_has_no_auto_key(): void
    {
        $this->assertSame(['participant_uid', 'failures', 'locked_until', 'unlocked_until'], array_keys($this->schema('finance_chat_unlocks')));
        $this->assertSame(1, $this->schema('finance_chat_unlocks')['participant_uid']['pk']);
    }

    #[Test]
    public function the_nullability_is_what_the_repositories_rely_on(): void
    {
        $messages = $this->schema('messages');
        $this->assertSame(1, $messages['body']['notnull']);
        $this->assertSame(1, $messages['created_at']['notnull'], 'no database default: the clock writes it');

        $unlocks = $this->schema('finance_chat_unlocks');
        $this->assertSame(0, $unlocks['locked_until']['notnull']);
        $this->assertSame(0, $unlocks['unlocked_until']['notnull']);

        $reports = $this->schema('finance_chat_reports');
        $this->assertSame(1, $reports['snapshot']['notnull']);
        $this->assertContains($reports['snapshot']['type'], ['TEXT', 'MEDIUMTEXT'], 'a snapshot is a text column');
    }

    #[Test]
    public function the_declared_indexes_exist_and_the_unique_ones_are_unique(): void
    {
        $messages = $this->indexes('messages');
        $this->assertArrayHasKey('idx_messages_pair', $messages);
        $this->assertArrayHasKey('idx_messages_pair_rev', $messages);
        $this->assertFalse($messages['idx_messages_pair'], 'a conversation is not unique: many messages per pair');

        $this->assertTrue($this->indexes('finance_chat_reports')['uq_finance_report_id'], 'one report, one row');
        $this->assertArrayHasKey('idx_mssg_meta_receiver', $this->indexes('mssg_meta'));
    }

    #[Test]
    public function the_database_refuses_a_second_report_under_one_id(): void
    {
        $this->h->db->execute(
            'INSERT INTO finance_chat_reports (report_id, mode, date_from, date_to, created_by_uid, created_by_name, totals_json, snapshot, created_at) '
            . "VALUES ('FR00000000000000000000', 'daily', '2026-11-11', '2026-11-11', 'C_44', 'x', '{}', '{}', '2026-11-11 09:00:00')",
        );

        $this->expectException(\PDOException::class);

        $this->h->db->execute(
            'INSERT INTO finance_chat_reports (report_id, mode, date_from, date_to, created_by_uid, created_by_name, totals_json, snapshot, created_at) '
            . "VALUES ('FR00000000000000000000', 'daily', '2026-11-11', '2026-11-11', 'C_44', 'x', '{}', '{}', '2026-11-11 09:00:00')",
        );
    }

    #[Test]
    public function an_unread_marker_is_a_counter_and_two_for_one_pair_are_two_rows(): void
    {
        $this->h->unread->mark(Address::parse('T_12'), Address::parse('A_5'));
        $this->h->unread->mark(Address::parse('T_12'), Address::parse('A_5'));

        $this->assertSame(2, $this->h->count('mssg_meta'), 'the marker has no unique key: it counts');
    }

    // ──────────────────────────────────────────────────────────────────────
    // EVERY REPOSITORY METHOD, AGAINST THE SCHEMA
    // ──────────────────────────────────────────────────────────────────────

    #[Test]
    public function the_message_repository_runs_every_method_against_the_schema(): void
    {
        $a = Address::parse('T_12');
        $b = Address::parse('A_5');
        $at = new \DateTimeImmutable('2026-11-11 09:00:00');

        $id = $this->h->messages->insert($a, $b, Body::from('bonjour'), $at);
        $this->assertGreaterThan(0, $id);

        $rows = $this->h->messages->conversation($b, $a, 10);
        $this->assertSame('bonjour', $rows[0]['body']);
        $this->assertSame($id, (int) $rows[0]['id']);

        $activity = $this->h->messages->lastActivity($a);
        $this->assertSame('2026-11-11 09:00:00', $activity[0]['last_at']);

        $this->assertSame(0, $this->h->messages->countMalformed('sender_id'));
        $this->assertSame(0, $this->h->messages->countMalformed('receiver_id'));
    }

    #[Test]
    public function the_message_repository_refuses_a_column_it_was_not_built_to_count(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->h->messages->countMalformed('body');
    }

    #[Test]
    public function the_unread_repository_runs_every_method_against_the_schema(): void
    {
        $t = Address::parse('T_12');
        $a = Address::parse('A_5');

        $this->h->unread->mark($t, $a);
        $this->h->unread->mark($t, $a);
        $this->h->unread->mark(Address::parse('P_f1'), $a);

        $this->assertSame(3, $this->h->unread->totalFor($a));
        $this->assertEqualsCanonicalizing(['T_12' => 2, 'P_f1' => 1], $this->h->unread->bySender($a));
        $this->assertSame(2, $this->h->unread->clearFrom($t, $a));
        // The P_f1 marker was written with no message behind it: one orphan. The
        // T_12 markers were cleared, and their messages never existed to pair with.
        $this->assertSame(1, $this->h->unread->countOrphans());
    }

    #[Test]
    public function the_report_repository_runs_every_method_against_the_schema(): void
    {
        $id = ReportId::fresh();

        $this->h->reports->insert([
            'report_id' => $id->value, 'mode' => 'daily', 'date_from' => '2026-11-11', 'date_to' => '2026-11-11',
            'created_by_uid' => 'C_44', 'created_by_name' => 'Awa', 'totals_json' => '{"solde":1}',
            'snapshot' => '{"v":1}', 'created_at' => '2026-11-11 09:00:00',
        ]);

        $found = $this->h->reports->find($id);
        $this->assertSame('{"v":1}', $found['snapshot']);
        $this->assertNull($this->h->reports->find(ReportId::fresh()));
        $this->assertSame(0, $this->h->reports->countMalformedIds());
    }

    #[Test]
    public function a_later_save_can_clear_a_window_the_upsert_must_update_every_state_column(): void
    {
        $until = new \DateTimeImmutable('2026-11-11 10:00:00', new \DateTimeZone(date_default_timezone_get()));

        $this->h->unlocks->save('C_44', new UnlockState(0, null, $until));
        $this->h->unlocks->save('C_44', new UnlockState(0, null, null));

        $this->assertNull($this->h->unlocks->read('C_44')->unlockedUntil, 'the upsert wrote the NULL too');
    }

    #[Test]
    public function the_unlock_repository_round_trips_the_state_through_the_upsert(): void
    {
        $this->assertEquals(UnlockState::fresh(), $this->h->unlocks->read('C_44'), 'no row is a fresh state');

        $until = new \DateTimeImmutable('2026-11-11 10:00:00', new \DateTimeZone(date_default_timezone_get()));
        $this->h->unlocks->save('C_44', new UnlockState(2, null, $until));
        $this->h->unlocks->save('C_44', new UnlockState(4, $until->modify('+5 minutes'), $until));

        $state = $this->h->unlocks->read('C_44');

        $this->assertSame(4, $state->failures, 'the second save overwrites the first');
        $this->assertSame('2026-11-11 10:05:00', $state->lockedUntil?->format('Y-m-d H:i:s'));
        $this->assertSame(1, $this->h->count('finance_chat_unlocks'), 'one row per participant');
    }

    // ──────────────────────────────────────────────────────────────────────
    // EVERY COLUMN IS ACCOUNTED FOR
    // ──────────────────────────────────────────────────────────────────────

    #[Test]
    public function every_declared_column_is_read_or_written_by_a_repository(): void
    {
        $repositories = [
            'messages'               => 'Infrastructure/Persistence/MessageRepository.php',
            'mssg_meta'              => 'Infrastructure/Persistence/UnreadRepository.php',
            'finance_chat_reports'   => 'Infrastructure/Persistence/ReportRepository.php',
            'finance_chat_unlocks'   => 'Infrastructure/Persistence/UnlockRepository.php',
        ];

        $root = dirname(__DIR__, 2);

        foreach ($repositories as $table => $file) {
            $code = PhpSource::codeOf($root . '/' . $file);

            foreach (array_keys($this->schema($table)) as $column) {
                if ($column === 'id') {
                    continue;
                }

                $this->assertMatchesRegularExpression(
                    '/\b' . preg_quote($column, '/') . '\b/',
                    $code,
                    "{$table}.{$column} is declared but no repository names it",
                );
            }
        }
    }

    #[Test]
    public function the_party_prefixes_the_schema_accepts_are_the_ones_the_address_accepts(): void
    {
        // The DataQuality LIKE patterns hard-code the four prefixes; the address
        // pattern hard-codes them too. They must be the same four.
        foreach (Party::cases() as $party) {
            $this->assertNotNull(Address::of($party, '7'));
        }
    }
}
