<?php

declare(strict_types=1);

namespace Plugins\SchoolMessaging\Tests\Unit;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Plugins\SchoolMessaging\Domain\Finance\Cents;
use Plugins\SchoolMessaging\Domain\Finance\ReportTotals;

final class ReportTotalsTest extends TestCase
{
    #[Test]
    public function the_solde_is_collected_minus_payroll_minus_net_expenses(): void
    {
        // report.php:176-184.
        $t = ReportTotals::of(Cents::of(10_000), Cents::of(4_000), Cents::of(3_000), Cents::of(500), Cents::of(250));

        $this->assertSame(2_500, $t->expensesNet->value, 'gross 3000 less returned 500');
        $this->assertSame(10_000 - 4_000 - 2_500, $t->solde->value);
    }

    #[Test]
    public function returns_can_exceed_nothing_and_the_net_can_go_negative(): void
    {
        $t = ReportTotals::of(Cents::zero(), Cents::zero(), Cents::of(100), Cents::of(300), Cents::zero());

        $this->assertSame(-200, $t->expensesNet->value);
        $this->assertTrue($t->expensesNet->isNegative());
    }

    #[Test]
    public function pending_is_reported_but_never_deducted(): void
    {
        // report.php:147-155 — "information, not deducted".
        $t = ReportTotals::of(Cents::of(1_000), Cents::zero(), Cents::zero(), Cents::zero(), Cents::of(999));

        $this->assertSame(1_000, $t->solde->value);
        $this->assertSame(999, $t->pending->value);
    }

    #[Test]
    public function to_array_is_integers_under_the_snapshots_keys(): void
    {
        $t = ReportTotals::of(Cents::of(1), Cents::of(2), Cents::of(3), Cents::of(4), Cents::of(5));

        $this->assertSame(
            ['collected', 'payroll', 'expenses_gross', 'returns', 'expenses_net', 'solde', 'pending'],
            array_keys($t->toArray()),
        );
        foreach ($t->toArray() as $figure) {
            $this->assertIsInt($figure);
        }
    }
}
