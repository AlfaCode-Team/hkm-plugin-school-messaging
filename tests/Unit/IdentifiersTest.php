<?php

declare(strict_types=1);

namespace Plugins\SchoolMessaging\Tests\Unit;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Plugins\SchoolMessaging\Domain\Finance\ExpenseId;
use Plugins\SchoolMessaging\Domain\Finance\Pin;
use Plugins\SchoolMessaging\Domain\Finance\ReportId;
use Plugins\SchoolMessaging\Domain\Shared\SameOrigin;

final class IdentifiersTest extends TestCase
{
    #[Test]
    public function a_fresh_report_id_matches_the_legacy_pattern(): void
    {
        $id = ReportId::fresh();

        $this->assertMatchesRegularExpression(ReportId::PATTERN, $id->value);
        $this->assertSame(22, strlen($id->value));
        $this->assertNotSame(ReportId::fresh()->value, $id->value, 'ten random bytes are not a counter');
    }

    #[Test]
    public function a_report_id_is_parsed_strictly(): void
    {
        $this->assertNotNull(ReportId::parse('FR' . str_repeat('a', 20)));
        $this->assertNull(ReportId::parse('FR' . str_repeat('A', 20)), 'lower-case hex only');
        $this->assertNull(ReportId::parse('FR' . str_repeat('a', 19)));
        $this->assertNull(ReportId::parse('../FR' . str_repeat('a', 20)));
    }

    #[Test]
    public function an_expense_id_is_twelve_upper_case_hex_after_exp(): void
    {
        $this->assertNotNull(ExpenseId::parse('EXP0123456789AB'));
        $this->assertNull(ExpenseId::parse('EXP0123456789ab'));
        $this->assertNull(ExpenseId::parse('EXP0123456789A'));
        $this->assertNull(ExpenseId::parse('XXP0123456789AB'));
    }

    #[Test]
    public function a_pin_is_exactly_five_ascii_digits(): void
    {
        $this->assertTrue(Pin::isWellFormed('01234'));
        $this->assertFalse(Pin::isWellFormed('1234'));
        $this->assertFalse(Pin::isWellFormed('123456'));
        $this->assertFalse(Pin::isWellFormed('12a45'));
        $this->assertFalse(Pin::isWellFormed(' 1234'));
    }

    #[Test]
    public function a_request_with_no_origin_is_allowed_and_a_foreign_one_is_not(): void
    {
        $this->assertTrue(SameOrigin::allows('', 'school.test'));
        $this->assertTrue(SameOrigin::allows('https://school.test', 'school.test'));
        $this->assertTrue(SameOrigin::allows('http://school.test:8080', 'school.test:8080'));
        $this->assertFalse(SameOrigin::allows('https://evil.test', 'school.test'));
        $this->assertFalse(SameOrigin::allows('https://school.test', 'school.test:8443'), 'the port counts');
        $this->assertFalse(SameOrigin::allows('not a url', 'school.test'));
    }
}
