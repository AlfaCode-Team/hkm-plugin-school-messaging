<?php

declare(strict_types=1);

namespace Plugins\SchoolMessaging\Tests\Unit;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Plugins\SchoolMessaging\Domain\Messaging\Conversation;
use Plugins\SchoolMessaging\Domain\Shared\Address;

final class ConversationTest extends TestCase
{
    #[Test]
    public function both_directions_name_the_same_conversation(): void
    {
        $a = Address::parse('T_12');
        $b = Address::parse('A_5');

        $this->assertSame(
            Conversation::between($a, $b)->id(),
            Conversation::between($b, $a)->id(),
        );
    }

    #[Test]
    public function the_id_is_the_sorted_pair_joined_by_two_underscores_as_the_chat_writes_it(): void
    {
        // firebase/chat.php:516 — `[a,b].sort().join("__")`.
        $this->assertSame('A_5__T_12', Conversation::between(Address::parse('T_12'), Address::parse('A_5'))->id());
    }

    #[Test]
    public function a_conversation_with_oneself_is_refused(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Conversation::between(Address::parse('T_12'), Address::parse('T_12'));
    }

    #[Test]
    public function the_peer_is_the_other_end_and_a_stranger_has_none(): void
    {
        $me    = Address::parse('T_12');
        $other = Address::parse('A_5');
        $conv  = Conversation::between($me, $other);

        $this->assertTrue($conv->peerOf($me)->equals($other));
        $this->assertTrue($conv->includes($other));
        $this->assertFalse($conv->includes(Address::parse('P_1')));

        $this->expectException(\InvalidArgumentException::class);
        $conv->peerOf(Address::parse('P_1'));
    }
}
