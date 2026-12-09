<?php

declare(strict_types=1);

namespace Plugins\SchoolMessaging\Tests\Unit;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Plugins\SchoolMessaging\API\Enums\Party;
use Plugins\SchoolMessaging\Domain\Shared\Author;

final class AuthorTest extends TestCase
{
    #[Test]
    public function only_the_comptable_generates_a_report_and_posts_a_card(): void
    {
        $comptable = Author::of(Party::Comptable, '44');
        $admin     = Author::of(Party::Admin, '5');

        $this->assertTrue($comptable->mayGenerateReport());
        $this->assertTrue($comptable->mayPostExpenseCard());
        $this->assertFalse($admin->mayGenerateReport(), 'the Direction views a report, it does not build one');
        $this->assertFalse($admin->mayPostExpenseCard());
    }

    #[Test]
    public function finance_is_the_direction_and_the_comptable_and_nobody_else(): void
    {
        $this->assertTrue(Author::of(Party::Admin, '5')->mayUseFinance());
        $this->assertTrue(Author::of(Party::Comptable, '44')->mayUseFinance());
        $this->assertFalse(Author::of(Party::Teacher, '12')->mayUseFinance());
        $this->assertFalse(Author::of(Party::Family, 'f1')->mayUseFinance());
    }

    #[Test]
    public function the_address_is_the_prefix_and_the_id(): void
    {
        $this->assertSame('T_12', Author::of(Party::Teacher, '12')->address()->toString());
    }

    #[Test]
    public function an_empty_or_oversized_id_is_refused(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Author::of(Party::Teacher, '   ');
    }

    #[Test]
    public function an_id_of_64_characters_is_refused_and_63_is_not(): void
    {
        // Address::PATTERN admits 63 characters after the prefix; an Author that
        // accepted 64 would build an address that can never be stored or parsed.
        $this->assertSame(63, strlen(Author::of(Party::Teacher, str_repeat('a', 63))->id));

        $this->expectException(\InvalidArgumentException::class);
        Author::of(Party::Teacher, str_repeat('a', 64));
    }

    #[Test]
    public function an_id_with_a_slash_is_refused(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Author::of(Party::Teacher, '1/2');
    }
}
