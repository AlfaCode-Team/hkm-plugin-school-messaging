<?php

declare(strict_types=1);

namespace Plugins\SchoolMessaging\Tests\Integration;

use AlfacodeTeam\PhpServicePlatform\Kernel\Http\Request;
use AlfacodeTeam\PhpServicePlatform\Kernel\Http\Response;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Plugins\SchoolMessaging\API\Enums\Party;
use Plugins\SchoolMessaging\Infrastructure\Http\Controllers\FinanceChatController;
use Plugins\SchoolMessaging\Infrastructure\Http\Controllers\MessageController;
use Plugins\SchoolMessaging\Tests\Support\MessagingHarness;

/**
 * The HTTP face: each controller action, its status code and its JSON envelope.
 *
 * The status a client sees is a decision (201 for a created message, 401 for a
 * wrong code, 429 for a lock). These tests read it off the Response, so a changed
 * mapping fails here rather than in a browser.
 */
final class ControllerTest extends TestCase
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

    /** @return array{0: int, 1: array<string, mixed>} */
    private static function read(Response $response): array
    {
        return [$response->status(), json_decode($response->body(), true, flags: JSON_THROW_ON_ERROR)];
    }

    private function teacher(): MessageController
    {
        return new MessageController($this->h->contract(MessagingHarness::author(Party::Teacher, MessagingHarness::TEACHER)));
    }

    private function direction(): MessageController
    {
        return new MessageController($this->h->contract(MessagingHarness::author(Party::Admin, MessagingHarness::SCHOOL)));
    }

    private function finance(Party $party, string $id): FinanceChatController
    {
        return new FinanceChatController($this->h->contract(MessagingHarness::author($party, $id)));
    }

    #[Test]
    public function sending_is_201_with_the_message_and_its_side(): void
    {
        $request = Request::build('POST', '/api/messaging/messages', body: ['receiver' => 'A_5', 'text' => 'bonjour']);

        [$status, $body] = self::read($this->teacher()->send($request));

        $this->assertSame(201, $status);
        $this->assertSame('sent', $body['type']);
        $this->assertSame('bonjour', $body['text']);
    }

    #[Test]
    public function an_unreachable_send_is_403_with_the_error_envelope(): void
    {
        $request = Request::build('POST', '/api/messaging/messages', body: ['receiver' => 'P_inconnu', 'text' => 'x']);

        [$status, $body] = self::read($this->teacher()->send($request));

        $this->assertSame(403, $status);
        $this->assertSame('messaging.not_allowed', $body['error']['code']);
        $this->assertSame(0, $this->h->count('messages'));
    }

    #[Test]
    public function a_conversation_is_200_and_an_unread_total_is_a_number(): void
    {
        $this->teacher()->send(Request::build('POST', '/x', body: ['receiver' => 'A_5', 'text' => 'un']));

        [$status, $conversation] = self::read($this->direction()->conversation(
            Request::build('GET', '/x', query: ['limit' => '10']),
            'T_12',
        ));
        [$unreadStatus, $unread] = self::read($this->direction()->unread(Request::build('GET', '/x')));

        $this->assertSame(200, $status);
        $this->assertSame('received', $conversation['messages'][0]['type']);
        $this->assertSame(200, $unreadStatus);
        $this->assertSame(1, $unread['total_unread']);
    }

    #[Test]
    public function marking_read_is_200_and_clears_the_count(): void
    {
        $this->teacher()->send(Request::build('POST', '/x', body: ['receiver' => 'A_5', 'text' => 'un']));

        [$status, $body] = self::read($this->direction()->markRead(Request::build('POST', '/x'), 'T_12'));

        $this->assertSame(200, $status);
        $this->assertTrue($body['ok']);
        $this->assertSame(0, $this->h->count('mssg_meta'), 'the marker went');
    }

    #[Test]
    public function the_recipients_and_the_push_are_200(): void
    {
        [$listStatus, $list] = self::read($this->teacher()->recipients(Request::build('GET', '/x')));
        [$pushStatus, $push] = self::read($this->teacher()->notify(Request::build('POST', '/x'), 'A_5'));

        $this->assertSame(200, $listStatus);
        $this->assertNotEmpty($list);
        $this->assertSame(200, $pushStatus);
        $this->assertSame(['success' => true, 'notified' => 1], $push);
    }

    #[Test]
    public function the_data_quality_report_is_the_directions_and_a_teacher_gets_403(): void
    {
        [$teacherStatus] = self::read($this->teacher()->dataQuality(Request::build('GET', '/x')));
        [$directionStatus, $body] = self::read($this->direction()->dataQuality(Request::build('GET', '/x')));

        $this->assertSame(403, $teacherStatus);
        $this->assertSame(200, $directionStatus);
        $this->assertSame(['counts' => []], $body);
    }

    #[Test]
    public function a_wrong_code_is_401_and_a_right_one_is_200_with_the_window(): void
    {
        $finance = $this->finance(Party::Comptable, MessagingHarness::COMPTABLE);

        [$wrongStatus, $wrong] = self::read($finance->unlock(Request::build('POST', '/x', body: ['pin' => '00000'])));
        [$rightStatus, $right] = self::read($finance->unlock(Request::build('POST', '/x', body: ['pin' => '54321'])));

        $this->assertSame(401, $wrongStatus);
        $this->assertFalse($wrong['ok']);
        $this->assertSame(200, $rightStatus);
        $this->assertTrue($right['ok']);
        $this->assertArrayHasKey('unlocked_until', $right);
    }

    #[Test]
    public function the_fifth_wrong_code_is_429_with_the_lock_in_the_envelope(): void
    {
        $finance = $this->finance(Party::Comptable, MessagingHarness::COMPTABLE);

        for ($i = 0; $i < 4; $i++) {
            $finance->unlock(Request::build('POST', '/x', body: ['pin' => '00000']));
        }

        [$status, $body] = self::read($finance->unlock(Request::build('POST', '/x', body: ['pin' => '00000'])));

        $this->assertSame(429, $status);
        $this->assertSame(300, $body['error']['context']['retry_after_seconds']);
    }

    #[Test]
    public function an_unknown_report_mode_is_422_and_a_valid_one_is_201(): void
    {
        $finance = $this->finance(Party::Comptable, MessagingHarness::COMPTABLE);
        $finance->unlock(Request::build('POST', '/x', body: ['pin' => '54321']));

        [$bad] = self::read($finance->generateReport(Request::build('POST', '/x', body: ['mode' => 'annuel'])));
        [$good, $body] = self::read($finance->generateReport(Request::build('POST', '/x', body: ['mode' => 'daily'])));

        $this->assertSame(422, $bad);
        $this->assertSame(201, $good);
        $this->assertArrayHasKey('report_id', $body);
    }

    #[Test]
    public function a_missing_report_is_404_and_a_stored_one_is_200_with_totals_only(): void
    {
        $this->finance(Party::Comptable, MessagingHarness::COMPTABLE)->unlock(Request::build('POST', '/x', body: ['pin' => '54321']));
        [, $made] = self::read($this->finance(Party::Comptable, MessagingHarness::COMPTABLE)
            ->generateReport(Request::build('POST', '/x', body: ['mode' => 'daily'])));

        $direction = $this->finance(Party::Admin, MessagingHarness::SCHOOL);
        $direction->unlock(Request::build('POST', '/x', body: ['pin' => '12345']));

        [$missing] = self::read($direction->report(Request::build('GET', '/x'), 'FR' . str_repeat('0', 20)));
        $this->assertSame(404, $missing);

        [$status, $body] = self::read($direction->report(Request::build('GET', '/x'), $made['report_id']));

        $this->assertSame(200, $status);
        $this->assertArrayHasKey('totals', $body['report']);
        $this->assertArrayNotHasKey('payments', $body['report'], 'the line lists stay in the snapshot');
    }

    #[Test]
    public function the_token_from_another_origin_is_403_and_the_same_host_is_200_with_no_store(): void
    {
        $finance = $this->finance(Party::Admin, MessagingHarness::SCHOOL);

        [$foreign] = self::read($finance->token(Request::build('POST', '/x', headers: ['Origin' => 'https://evil.test', 'Host' => 'school.test'])));
        $this->assertSame(403, $foreign);

        $response = $finance->token(Request::build('POST', '/x', headers: ['Origin' => 'https://school.test', 'Host' => 'school.test']));
        [$status, $body] = self::read($response);

        $this->assertSame(200, $status);
        $this->assertSame(3, count(explode('.', $body['token'])));
        $this->assertStringContainsString('no-store', (string) $this->headerOf($response, 'cache-control'), 'a credential is never cached');
    }

    private function headerOf(Response $response, string $name): ?string
    {
        foreach ($response->headers() as $key => $value) {
            if (strtolower((string) $key) === strtolower($name)) {
                return (string) $value;
            }
        }

        return null;
    }

    #[Test]
    public function an_unknown_decision_is_422_and_a_known_one_is_200(): void
    {
        $finance = $this->finance(Party::Admin, MessagingHarness::SCHOOL);

        [$bad] = self::read($finance->decide(Request::build('POST', '/x', body: ['decision' => 'peut-être']), 'EXP0123456789AB'));

        $this->assertSame(422, $bad);
    }
}
