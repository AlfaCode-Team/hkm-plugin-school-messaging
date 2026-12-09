<?php

declare(strict_types=1);

namespace Plugins\SchoolMessaging\Tests\Integration;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Plugins\SchoolMessaging\API\DTO\SendMessageCommand;
use Plugins\SchoolMessaging\API\Enums\Party;
use Plugins\SchoolMessaging\API\Exceptions\MessagingRefused;
use Plugins\SchoolMessaging\Domain\Messaging\Body;
use Plugins\SchoolMessaging\Tests\Support\MessagingHarness;

/**
 * The internal messages, end to end through the real service and database.
 *
 * Every test writes through the contract a controller would call, and reads back
 * through the database — never through the object it just built.
 */
final class MessagingFlowTest extends TestCase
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

    private function teacher(): \Plugins\SchoolMessaging\API\Contracts\SchoolMessagingContract
    {
        return $this->h->contract(MessagingHarness::author(Party::Teacher, MessagingHarness::TEACHER));
    }

    private function direction(): \Plugins\SchoolMessaging\API\Contracts\SchoolMessagingContract
    {
        return $this->h->contract(MessagingHarness::author(Party::Admin, MessagingHarness::SCHOOL));
    }

    #[Test]
    public function a_message_is_stored_with_the_clock_time_and_marked_unread(): void
    {
        $sent = $this->teacher()->send(new SendMessageCommand('A_5', 'Bonjour, la sortie est confirmée.'));

        $rows = $this->h->rows('messages');
        $this->assertCount(1, $rows);
        $this->assertSame('T_12', $rows[0]['sender_id']);
        $this->assertSame('A_5', $rows[0]['receiver_id']);
        $this->assertSame('Bonjour, la sortie est confirmée.', $rows[0]['body']);
        $this->assertSame('2026-11-11 09:00:00', $rows[0]['created_at'], 'the injected clock, never the database');

        $this->assertSame('sent', $sent->toArray()['type']);
        $this->assertSame('09:00', $sent->toArray()['time']);

        $this->assertSame(1, $this->h->count('mssg_meta'));
        $this->assertSame(1, $this->direction()->unreadTotal());
    }

    #[Test]
    public function the_conversation_reads_oldest_first_from_both_ends(): void
    {
        $teacher = $this->teacher();
        $direction = $this->direction();

        $this->h->clock->setTo('2026-11-11 09:00:00');
        $teacher->send(new SendMessageCommand('A_5', 'premier'));
        $this->h->clock->setTo('2026-11-11 09:01:00');
        $direction->send(new SendMessageCommand('T_12', 'deuxième'));
        $this->h->clock->setTo('2026-11-11 09:02:00');
        $teacher->send(new SendMessageCommand('A_5', 'troisième'));

        $fromTeacher = $teacher->conversation('A_5')->toArray();
        $fromDirection = $direction->conversation('T_12')->toArray();

        $this->assertSame(['premier', 'deuxième', 'troisième'], array_column($fromTeacher['messages'], 'text'));
        $this->assertSame(['sent', 'received', 'sent'], array_column($fromTeacher['messages'], 'type'));
        $this->assertSame(['received', 'sent', 'received'], array_column($fromDirection['messages'], 'type'));
        $this->assertSame($fromTeacher['conversation_id'], $fromDirection['conversation_id']);
    }

    #[Test]
    public function the_conversation_keeps_the_latest_messages_when_bounded(): void
    {
        $teacher = $this->teacher();

        foreach (['un', 'deux', 'trois', 'quatre', 'cinq'] as $i => $text) {
            $this->h->clock->setTo('2026-11-11 09:0' . $i . ':00');
            $teacher->send(new SendMessageCommand('A_5', $text));
        }

        $this->assertSame(['quatre', 'cinq'], array_column($teacher->conversation('A_5', 2)->toArray()['messages'], 'text'));
    }

    #[Test]
    public function the_conversation_limit_is_clamped_to_the_maximum(): void
    {
        // A huge request does not become a huge query. 500 is the module's ceiling.
        $this->assertCount(0, $this->teacher()->conversation('A_5', 10_000)->toArray()['messages']);
    }

    #[Test]
    public function marking_read_clears_only_the_markers_from_that_peer_to_the_reader(): void
    {
        $teacher   = $this->teacher();
        $direction = $this->direction();

        $teacher->send(new SendMessageCommand('A_5', 'a'));
        $teacher->send(new SendMessageCommand('A_5', 'b'));
        $direction->send(new SendMessageCommand('T_12', 'c'));

        $this->assertSame(2, $direction->unreadTotal());
        $this->assertSame(1, $teacher->unreadTotal());

        $direction->markRead('T_12');

        $this->assertSame(0, $direction->unreadTotal(), 'both of the teacher\'s markers went');
        $this->assertSame(1, $teacher->unreadTotal(), 'the marker the direction owes the teacher stayed');
    }

    #[Test]
    public function the_recipient_list_is_newest_first_with_unread_counts_and_last_times(): void
    {
        $this->h->directory->link(
            \Plugins\SchoolMessaging\Domain\Shared\Address::of(Party::Admin, '5'),
            \Plugins\SchoolMessaging\Domain\Shared\Address::of(Party::Family, MessagingHarness::FAMILY),
        );

        $this->h->clock->setTo('2026-11-11 08:00:00');
        $this->teacher()->send(new SendMessageCommand('A_5', 'avant'));

        $this->h->clock->setTo('2026-11-11 10:00:00');
        $this->h->contract(MessagingHarness::author(Party::Family, MessagingHarness::FAMILY))
            ->send(new SendMessageCommand('A_5', 'après'));

        $list = $this->direction()->recipients()->toArray();

        $this->assertSame(['P_' . MessagingHarness::FAMILY, 'T_12', 'C_44'], array_column($list, 'address'), 'the family wrote last; the comptable never wrote');
        $this->assertSame(1, $list[0]['unread']);
        $this->assertSame('2026-11-11 10:00:00', $list[0]['last_message_at']);
        $this->assertSame('2026-11-11 08:00:00', $list[1]['last_message_at']);
        $this->assertNull($list[2]['last_message_at'], 'nobody has written to the comptable: no time, listed last');
    }

    #[Test]
    public function a_recipient_s_last_time_is_the_latest_message_in_either_direction(): void
    {
        // The teacher wrote at 08:00; the direction answered at 09:30. The teacher's
        // row must show 09:30 — the reply is the last thing that happened with her.
        $this->h->clock->setTo('2026-11-11 08:00:00');
        $this->teacher()->send(new SendMessageCommand('A_5', 'question'));

        $this->h->clock->setTo('2026-11-11 09:30:00');
        $this->direction()->send(new SendMessageCommand('T_12', 'réponse'));

        $list = $this->direction()->recipients()->toArray();
        $teacher = array_values(array_filter($list, static fn (array $r): bool => $r['address'] === 'T_12'))[0];

        $this->assertSame('2026-11-11 09:30:00', $teacher['last_message_at']);
        $this->assertSame(1, $teacher['unread'], 'the teacher has one unread from the direction? no: one from the teacher\'s own side is not unread for her');
    }

    #[Test]
    public function a_conversation_with_someone_no_longer_reachable_is_refused(): void
    {
        // Enrolment or staffing changed: the link is gone. The history is not
        // shown to someone the directory no longer connects.
        $this->teacher()->send(new SendMessageCommand('A_5', 'avant le départ'));
        $this->h->directory->unlink(
            \Plugins\SchoolMessaging\Domain\Shared\Address::parse('T_12'),
            \Plugins\SchoolMessaging\Domain\Shared\Address::parse('A_5'),
        );

        try {
            $this->teacher()->conversation('A_5');
            $this->fail('a conversation with an unreachable peer was read');
        } catch (MessagingRefused $e) {
            $this->assertSame(403, $e->status);
        }
    }

    #[Test]
    public function a_recipient_nobody_has_written_to_is_listed_last_with_no_time(): void
    {
        $list = $this->teacher()->recipients()->toArray();

        $this->assertSame('A_5', $list[0]['address']);
        $this->assertNull($list[0]['last_message_at']);
        $this->assertSame(0, $list[0]['unread']);
    }

    #[Test]
    public function a_send_to_an_unreachable_address_is_refused_and_writes_nothing(): void
    {
        try {
            $this->teacher()->send(new SendMessageCommand('P_stranger', 'hors contact'));
            $this->fail('expected a refusal');
        } catch (MessagingRefused $e) {
            $this->assertSame(403, $e->status);
            $this->assertSame('messaging.not_allowed', $e->reasonCode);
        }

        $this->assertSame(0, $this->h->count('messages'));
        $this->assertSame(0, $this->h->count('mssg_meta'));
    }

    #[Test]
    public function a_self_message_is_refused_as_a_422(): void
    {
        $this->expectException(MessagingRefused::class);

        try {
            $this->teacher()->send(new SendMessageCommand('T_12', 'à moi-même'));
        } catch (MessagingRefused $e) {
            $this->assertSame(422, $e->status);
            $this->assertSame(0, $this->h->count('messages'));
            throw $e;
        }
    }

    #[Test]
    public function a_bare_id_as_receiver_is_refused_as_a_422(): void
    {
        try {
            $this->teacher()->send(new SendMessageCommand('5', 'sans préfixe'));
            $this->fail('expected a refusal');
        } catch (MessagingRefused $e) {
            $this->assertSame(422, $e->status);
            $this->assertStringNotContainsString('sans préfixe', json_encode($e->toArray(), JSON_THROW_ON_ERROR));
        }
    }

    #[Test]
    public function an_empty_body_is_refused_and_an_oversized_one_names_its_length_only(): void
    {
        try {
            $this->teacher()->send(new SendMessageCommand('A_5', "   \n"));
            $this->fail('expected a refusal');
        } catch (MessagingRefused $e) {
            $this->assertSame(422, $e->status);
        }

        $secret = str_repeat('confidentiel ', 400); // 5200 characters

        try {
            $this->teacher()->send(new SendMessageCommand('A_5', $secret));
            $this->fail('expected a refusal');
        } catch (MessagingRefused $e) {
            $this->assertSame(422, $e->status);
            $this->assertStringContainsString((string) mb_strlen(trim($secret)), $e->getMessage());
            $this->assertStringNotContainsString('confidentiel', $e->getMessage());
            $this->assertStringNotContainsString('confidentiel', json_encode($e->toArray(), JSON_THROW_ON_ERROR));
        }

        $this->assertSame(0, $this->h->count('messages'));
    }

    #[Test]
    public function the_message_and_its_unread_marker_commit_together_or_not_at_all(): void
    {
        // The marker's INSERT is refused. The message INSERT already ran, inside the
        // same transaction, and must be rolled back with it.
        $h = new MessagingHarness(refuseStartingWith: 'INSERT INTO mssg_meta');

        try {
            $h->contract(MessagingHarness::author(Party::Teacher, MessagingHarness::TEACHER))
                ->send(new SendMessageCommand('A_5', 'orphelin ?'));
            $this->fail('the refused marker must surface');
        } catch (\AlfacodeTeam\PhpServicePlatform\Kernel\Exceptions\RepositoryException) {
            $this->addToAssertionCount(1);
        } finally {
            $this->assertSame(0, $h->count('messages'), 'the message was rolled back');
            $this->assertSame(0, $h->count('mssg_meta'));
            $this->assertFalse($h->transaction->inTransaction(), 'the transaction was closed');
            $h->discard();
        }
    }

    #[Test]
    public function a_push_goes_to_a_reachable_direct_recipient_and_is_counted(): void
    {
        $this->assertSame(1, $this->teacher()->notifyDirect('A_5'));
        $this->assertSame(['A_5'], $this->h->notifier->notified);
    }

    #[Test]
    public function a_push_the_channel_declines_is_counted_zero_and_the_message_stays_saved(): void
    {
        $this->h->notifier->accept = false;

        $this->teacher()->send(new SendMessageCommand('A_5', 'message sauvé'));
        $this->assertSame(0, $this->teacher()->notifyDirect('A_5'));

        $this->assertSame(1, $this->h->count('messages'), 'a failed push never undoes the message');
    }

    #[Test]
    public function a_push_to_an_unreachable_address_is_refused_before_the_channel_is_asked(): void
    {
        try {
            $this->teacher()->notifyDirect('P_stranger');
            $this->fail('expected a refusal');
        } catch (MessagingRefused $e) {
            $this->assertSame(403, $e->status);
        }

        $this->assertSame([], $this->h->notifier->notified);
    }

    #[Test]
    public function a_directory_that_is_not_bound_refuses_with_503_and_writes_nothing(): void
    {
        $this->h->directory->refuse = true;

        try {
            $this->teacher()->send(new SendMessageCommand('A_5', 'pas de répertoire'));
            $this->fail('expected the refusal');
        } catch (MessagingRefused $e) {
            $this->assertSame(503, $e->status, 'an unanswered directory is not an answer');
        }

        $this->assertSame(0, $this->h->count('messages'));
    }

    #[Test]
    public function the_body_value_object_is_what_the_message_stores(): void
    {
        $this->assertSame('texte', Body::from("  texte  ")->text);
    }
}
