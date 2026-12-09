<?php

declare(strict_types=1);

namespace Plugins\SchoolMessaging\Tests\Integration;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Plugins\SchoolMessaging\API\DTO\SendMessageCommand;
use Plugins\SchoolMessaging\API\Enums\Party;
use Plugins\SchoolMessaging\Infrastructure\Http\Pages\MessagingPageProps;
use Plugins\SchoolMessaging\Tests\Support\MessagingHarness;

/**
 * The read model behind the thread list and the single-thread page.
 *
 * Two promises are asserted here, and they are the reason the list exists at
 * all: the reader sees only the conversations they are a party to, and the list
 * carries no message text. A conversation between two other people is written
 * into the table in every test, and its words are checked for absence in the
 * serialized list and in the page props. A list that leaked it would still
 * render correctly, so the assertion is on the bytes, not on the screen.
 */
final class ThreadsPageTest extends TestCase
{
    /** Text that belongs to a conversation the reader is not party to. */
    private const FOREIGN_TEXT = 'DOSSIER-ETRANGER-7731 : fiche médicale de l’élève';

    private MessagingHarness $h;

    protected function setUp(): void
    {
        $this->h = new MessagingHarness();
    }

    protected function tearDown(): void
    {
        $this->h->discard();
    }

    private function direction(): \Plugins\SchoolMessaging\API\Contracts\SchoolMessagingContract
    {
        return $this->h->contract(MessagingHarness::author(Party::Admin, MessagingHarness::SCHOOL));
    }

    private function teacher(): \Plugins\SchoolMessaging\API\Contracts\SchoolMessagingContract
    {
        return $this->h->contract(MessagingHarness::author(Party::Teacher, MessagingHarness::TEACHER));
    }

    /** Insert a message at a fixed time, so ordering is a test input and not a tie. */
    private function insertAt(string $sender, string $receiver, string $body, string $at): void
    {
        $this->h->db->execute(
            'INSERT INTO messages (sender_id, receiver_id, body, created_at) VALUES (:s, :r, :b, :at)',
            ['s' => $sender, 'r' => $receiver, 'b' => $body, 'at' => $at],
        );
    }

    /** Make a foreign conversation exist: two other people, one of them a family, talking to the school. */
    private function seedForeignConversation(): void
    {
        $this->h->directory->link(
            \Plugins\SchoolMessaging\Domain\Shared\Address::of(Party::Family, 'FAM-OTHER'),
            \Plugins\SchoolMessaging\Domain\Shared\Address::of(Party::Admin, MessagingHarness::SCHOOL),
        );
        $this->insertAt('P_FAM-OTHER', 'A_5', self::FOREIGN_TEXT, '2026-11-10 08:00:00');
        $this->insertAt('A_5', 'P_FAM-OTHER', 'Réponse à la famille étrangère', '2026-11-10 08:05:00');
    }

    #[Test]
    public function the_list_holds_one_row_per_counterpart_in_either_direction_newest_first(): void
    {
        $this->insertAt('A_5', 'T_12', 'Ancien message', '2026-11-01 10:00:00');
        $this->insertAt('T_12', 'A_5', 'Réponse de l’enseignant', '2026-11-05 10:00:00');
        $this->insertAt('A_5', 'C_44', 'Pour la comptabilité', '2026-11-09 10:00:00');

        $rows = $this->teacher()->threads()->threads;

        $this->assertSame(['A_5'], array_column($rows, 'address'), 'the teacher talks only to the direction');
        $this->assertSame('2026-11-05 10:00:00', $rows[0]['last_message_at'], 'the latest message in EITHER direction');
        $this->assertSame('admin', $rows[0]['party']);
    }

    #[Test]
    public function the_list_orders_conversations_newest_first_and_counts_unread_per_counterpart(): void
    {
        $this->insertAt('T_12', 'A_5', 'a', '2026-11-02 09:00:00');
        $this->insertAt('P_FAM-1', 'A_5', 'b', '2026-11-08 09:00:00');
        $this->insertAt('P_FAM-1', 'A_5', 'c', '2026-11-09 09:00:00');
        $this->h->unread->mark(\Plugins\SchoolMessaging\Domain\Shared\Address::of(Party::Family, 'FAM-1'), \Plugins\SchoolMessaging\Domain\Shared\Address::of(Party::Admin, MessagingHarness::SCHOOL));
        $this->h->unread->mark(\Plugins\SchoolMessaging\Domain\Shared\Address::of(Party::Family, 'FAM-1'), \Plugins\SchoolMessaging\Domain\Shared\Address::of(Party::Admin, MessagingHarness::SCHOOL));
        $this->h->unread->mark(\Plugins\SchoolMessaging\Domain\Shared\Address::of(Party::Teacher, MessagingHarness::TEACHER), \Plugins\SchoolMessaging\Domain\Shared\Address::of(Party::Admin, MessagingHarness::SCHOOL));

        $rows = $this->direction()->threads()->threads;

        $this->assertSame(['P_FAM-1', 'T_12'], array_column($rows, 'address'));
        $this->assertSame(2, $rows[0]['unread']);
        $this->assertSame(1, $rows[1]['unread']);
        $this->assertSame(['family', 'teacher'], array_column($rows, 'party'));
    }

    #[Test]
    public function a_conversation_between_two_other_people_is_not_in_the_reader_list(): void
    {
        $this->seedForeignConversation();
        $this->insertAt('T_12', 'A_5', 'Message de l’enseignante', '2026-11-03 09:00:00');

        $addresses = array_column($this->teacher()->threads()->threads, 'address');

        $this->assertSame(['A_5'], $addresses);
        $this->assertNotContains('P_FAM-OTHER', $addresses);
    }

    #[Test]
    public function the_list_carries_no_message_text_for_any_conversation(): void
    {
        $this->seedForeignConversation();
        $this->insertAt('A_5', 'T_12', 'Texte du message reçu par l’enseignante', '2026-11-03 09:00:00');

        $json = json_encode($this->direction()->threads()->toArray(), JSON_THROW_ON_ERROR);

        $this->assertStringNotContainsString(self::FOREIGN_TEXT, $json, 'a conversation the reader is not party to');
        $this->assertStringNotContainsString('Texte du message', $json, 'a conversation the reader IS party to');
        $this->assertStringNotContainsString('Réponse à la famille étrangère', $json);

        foreach ($this->direction()->threads()->threads as $row) {
            $this->assertSame(['address', 'party', 'name', 'unread', 'last_message_at'], array_keys($row));
        }
    }

    #[Test]
    public function the_page_props_for_the_list_carry_no_message_text_either(): void
    {
        $this->seedForeignConversation();
        $this->insertAt('A_5', 'T_12', 'Texte du message reçu par l’enseignante', '2026-11-03 09:00:00');

        $props = (new MessagingPageProps($this->teacher()))->threads(1, '/messaging/teacher/inbox');
        $json  = json_encode($props, JSON_THROW_ON_ERROR);

        $this->assertSame('ok', $props['state']);
        $this->assertStringNotContainsString(self::FOREIGN_TEXT, $json);
        $this->assertStringNotContainsString('Texte du message', $json);
    }

    #[Test]
    public function the_list_takes_names_from_the_directory_when_bound_and_leaves_them_null_when_not(): void
    {
        $this->insertAt('T_12', 'A_5', 'Bonjour', '2026-11-03 09:00:00');

        $named = $this->direction()->threads()->threads;
        $this->assertSame('M. Teacher', $named[0]['name'], 'the name the directory gives');

        // No link any more: the directory has no entry for the teacher, so no name.
        $this->h->directory->unlink(
            \Plugins\SchoolMessaging\Domain\Shared\Address::of(Party::Teacher, MessagingHarness::TEACHER),
            \Plugins\SchoolMessaging\Domain\Shared\Address::of(Party::Admin, MessagingHarness::SCHOOL),
        );
        $unnamed = $this->direction()->threads()->threads;
        $this->assertSame(['T_12'], array_column($unnamed, 'address'), 'the thread is still listed');
        $this->assertNull($unnamed[0]['name'], 'no name is invented from the address');
    }

    #[Test]
    public function a_legacy_counterpart_that_does_not_parse_is_listed_with_no_party_and_is_not_hidden(): void
    {
        $this->insertAt('12', 'A_5', 'ancien identifiant nu', '2026-11-04 09:00:00');

        $rows = $this->direction()->threads()->threads;

        $this->assertSame(['12'], array_column($rows, 'address'), 'a bare legacy id is counted, not dropped');
        $this->assertNull($rows[0]['party']);
    }

    #[Test]
    public function a_conversation_with_oneself_is_not_a_thread(): void
    {
        $this->insertAt('A_5', 'A_5', 'note à soi-même', '2026-11-04 09:00:00');

        $this->assertSame([], $this->direction()->threads()->threads);
    }

    #[Test]
    public function the_list_is_paged_and_a_page_past_the_end_is_clamped_to_the_last(): void
    {
        for ($i = 1; $i <= 30; $i++) {
            $this->insertAt("P_FAM-{$i}", 'A_5', "m{$i}", sprintf('2026-11-%02d 09:00:00', min(28, $i)));
        }

        $props = (new MessagingPageProps($this->direction()))->threads(99, '/messaging/inbox');

        $this->assertSame(30, $props['total']);
        $this->assertSame(2, $props['pages']);
        $this->assertSame(2, $props['page'], 'the page the pager can actually reach');
        $this->assertCount(5, $props['threads']);
        $this->assertSame(MessagingPageProps::PAGE_SIZE, $props['per_page']);
    }

    #[Test]
    public function an_unbound_directory_leaves_the_list_working_and_refuses_only_the_thread(): void
    {
        $this->insertAt('T_12', 'A_5', 'Message avant', '2026-11-03 09:00:00');
        $this->h->directory->refuse = true;

        $this->assertSame(['T_12'], array_column($this->direction()->threads()->threads, 'address'));

        $thread = (new MessagingPageProps($this->direction()))->thread('T_12', '/messaging/inbox');

        $this->assertSame('unavailable', $thread['state']);
        $this->assertArrayNotHasKey('messages', $thread);
        $this->assertStringNotContainsString('Message avant', json_encode($thread, JSON_THROW_ON_ERROR));
    }

    #[Test]
    public function a_thread_the_reader_may_not_write_to_is_refused_and_its_text_never_reaches_the_props(): void
    {
        $this->seedForeignConversation();

        // The teacher is not linked to the family, so the directory refuses the peer.
        $thread = (new MessagingPageProps($this->teacher()))->thread('P_FAM-OTHER', '/messaging/teacher/inbox');

        $this->assertSame('refused', $thread['state']);
        $this->assertArrayNotHasKey('messages', $thread);
        $this->assertStringNotContainsString(self::FOREIGN_TEXT, json_encode($thread, JSON_THROW_ON_ERROR));
    }

    #[Test]
    public function a_malformed_peer_in_the_url_is_refused_as_invalid(): void
    {
        $thread = (new MessagingPageProps($this->direction()))->thread('../../etc', '/messaging/inbox');

        $this->assertSame('refused', $thread['state']);
        $this->assertStringContainsString('Destinataire invalide', $thread['message']);
    }

    #[Test]
    public function an_open_thread_shows_its_messages_oldest_first_with_the_side_of_each(): void
    {
        $this->teacher()->send(new SendMessageCommand('A_5', 'Bonjour, la sortie est confirmée.'));
        $this->direction()->send(new SendMessageCommand('T_12', 'Merci, bien reçu.'));

        $thread = (new MessagingPageProps($this->teacher()))->thread('A_5', '/messaging/teacher/inbox');

        $this->assertSame('ok', $thread['state']);
        $this->assertSame('A_5', $thread['peer']);
        $this->assertSame(['sent', 'received'], array_column($thread['messages'], 'type'));
        $this->assertSame('Merci, bien reçu.', $thread['messages'][1]['text']);
        $this->assertSame(['id', 'type', 'text', 'sent_at'], array_keys($thread['messages'][0]));
    }

    #[Test]
    public function the_thread_page_never_shows_a_conversation_the_reader_is_not_party_to_even_when_the_peer_is_reachable(): void
    {
        $this->seedForeignConversation();
        // The teacher is linked to the family here, so the directory allows the peer.
        $this->h->directory->link(
            \Plugins\SchoolMessaging\Domain\Shared\Address::of(Party::Teacher, MessagingHarness::TEACHER),
            \Plugins\SchoolMessaging\Domain\Shared\Address::of(Party::Family, 'FAM-OTHER'),
        );

        $thread = (new MessagingPageProps($this->teacher()))->thread('P_FAM-OTHER', '/messaging/teacher/inbox');

        $this->assertSame('ok', $thread['state']);
        $this->assertSame([], $thread['messages'], 'the teacher is not a party to A_5 ↔ P_FAM-OTHER');
        $this->assertStringNotContainsString(self::FOREIGN_TEXT, json_encode($thread, JSON_THROW_ON_ERROR));
    }
}
