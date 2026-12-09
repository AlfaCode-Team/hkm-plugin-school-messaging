<?php

declare(strict_types=1);

namespace Plugins\SchoolMessaging\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Plugins\SchoolMessaging\API\Enums\Party;
use Plugins\SchoolMessaging\Domain\Shared\Address;

final class AddressTest extends TestCase
{
    #[Test]
    public function the_four_prefixes_are_the_four_parties(): void
    {
        $this->assertSame('A', Party::Admin->prefix());
        $this->assertSame('T', Party::Teacher->prefix());
        $this->assertSame('P', Party::Family->prefix());
        $this->assertSame('C', Party::Comptable->prefix());
    }

    #[Test]
    public function a_bare_id_is_not_an_address(): void
    {
        // The legacy's `messages.sender_id` holds `5` for a teacher AND a school.
        // Two of them must never compare equal, so a bare id is refused outright.
        $this->expectException(\InvalidArgumentException::class);
        Address::parse('5');
    }

    #[Test]
    public function the_same_id_under_two_prefixes_is_two_addresses(): void
    {
        $teacher = Address::parse('T_5');
        $school  = Address::parse('A_5');

        $this->assertFalse($teacher->equals($school));
        $this->assertSame('T_5', $teacher->toString());
        $this->assertSame('A_5', $school->toString());
    }

    #[Test]
    public function a_family_id_with_its_uniqid_shape_is_accepted(): void
    {
        $this->assertSame('P_689ec97ace23c', Address::parse('P_689ec97ace23c')->toString());
    }

    #[DataProvider('malformed')]
    #[Test]
    public function anything_outside_the_pattern_is_refused(string $raw): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Address::parse($raw);
    }

    /** @return iterable<string, array{string}> */
    public static function malformed(): iterable
    {
        yield 'unknown prefix'         => ['X_5'];
        yield 'lower-case prefix'      => ['t_5'];
        yield 'path traversal'         => ['T_../etc'];
        yield 'slash in the id'        => ['T_5/6'];
        yield 'dot in the id'          => ['T_5.6'];
        yield 'empty id'               => ['T_'];
        yield 'leading dash in the id' => ['T_-5'];
        yield 'too long'               => ['T_' . str_repeat('a', 64)];
        yield 'space'                  => ['T_5 6'];
    }

    #[Test]
    public function the_longest_id_the_pattern_allows_is_63_characters(): void
    {
        $this->assertSame(63, strlen(Address::parse('T_' . str_repeat('a', 63))->id));
    }

    #[Test]
    public function of_builds_from_a_party_and_an_id(): void
    {
        $this->assertSame('C_44', Address::of(Party::Comptable, '44')->toString());
    }

    #[Test]
    public function the_refusal_names_the_format_and_never_the_value(): void
    {
        try {
            Address::parse('secret-value-here');
            $this->fail('expected a refusal');
        } catch (\InvalidArgumentException $e) {
            $this->assertStringNotContainsString('secret-value-here', $e->getMessage());
            $this->assertStringContainsString('T_12', $e->getMessage(), 'the format is named instead');
        }
    }
}
