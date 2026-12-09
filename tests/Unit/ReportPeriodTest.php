<?php

declare(strict_types=1);

namespace Plugins\SchoolMessaging\Tests\Unit;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Plugins\SchoolMessaging\API\Enums\ReportMode;
use Plugins\SchoolMessaging\Domain\Finance\ReportPeriod;

final class ReportPeriodTest extends TestCase
{
    /** Wednesday 2026-11-11, as the school sees it. */
    private function today(): \DateTimeImmutable
    {
        return new \DateTimeImmutable('2026-11-11 10:00:00');
    }

    #[Test]
    public function daily_is_today_on_both_ends(): void
    {
        $p = ReportPeriod::resolve(ReportMode::Daily, $this->today());

        $this->assertSame(['2026-11-11', '2026-11-11'], [$p->from, $p->to]);
    }

    #[Test]
    public function weekly_starts_on_the_monday_of_the_week(): void
    {
        // WEEKDAY(CURDATE()) is 0 for Monday (report.php:52). Wednesday is 2.
        $p = ReportPeriod::resolve(ReportMode::Weekly, $this->today());

        $this->assertSame(['2026-11-09', '2026-11-11'], [$p->from, $p->to]);
    }

    #[Test]
    public function a_monday_is_its_own_week_start(): void
    {
        $p = ReportPeriod::resolve(ReportMode::Weekly, new \DateTimeImmutable('2026-11-09 08:00:00'));

        $this->assertSame('2026-11-09', $p->from);
    }

    #[Test]
    public function a_sunday_belongs_to_the_week_that_began_six_days_before(): void
    {
        $p = ReportPeriod::resolve(ReportMode::Weekly, new \DateTimeImmutable('2026-11-15 08:00:00'));

        $this->assertSame('2026-11-09', $p->from);
    }

    #[Test]
    public function monthly_starts_on_the_first(): void
    {
        $p = ReportPeriod::resolve(ReportMode::Monthly, $this->today());

        $this->assertSame(['2026-11-01', '2026-11-11'], [$p->from, $p->to]);
    }

    #[Test]
    public function custom_takes_the_two_dates_as_given(): void
    {
        $p = ReportPeriod::resolve(ReportMode::Custom, $this->today(), '2026-10-01', '2026-10-31');

        $this->assertSame(['2026-10-01', '2026-10-31'], [$p->from, $p->to]);
        $this->assertSame(30, $p->spanDays());
    }

    #[Test]
    public function a_custom_period_may_be_exactly_366_days_and_no_more(): void
    {
        $ok = ReportPeriod::resolve(ReportMode::Custom, $this->today(), '2025-11-11', '2026-11-12');
        $this->assertSame(366, $ok->spanDays());

        $this->expectException(\InvalidArgumentException::class);
        ReportPeriod::resolve(ReportMode::Custom, $this->today(), '2025-11-10', '2026-11-12');
    }

    /** @return iterable<string, array{string, string}> */
    public static function badCustom(): iterable
    {
        yield 'not a date'        => ['11/11/2026', '2026-11-12'];
        yield 'impossible date'   => ['2026-02-30', '2026-03-01'];
        yield 'reversed'          => ['2026-11-12', '2026-11-11'];
        yield 'missing end'       => ['2026-11-11', ''];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('badCustom')]
    #[Test]
    public function a_bad_custom_range_is_refused(string $from, string $to): void
    {
        $this->expectException(\InvalidArgumentException::class);
        ReportPeriod::resolve(ReportMode::Custom, $this->today(), $from, $to);
    }

    #[Test]
    public function the_label_is_the_legacys_french(): void
    {
        $this->assertSame('Quotidien · 11 nov. 2026', ReportPeriod::resolve(ReportMode::Daily, $this->today())->label());
        $this->assertSame('Mensuel · novembre 2026', ReportPeriod::resolve(ReportMode::Monthly, $this->today())->label());
        $this->assertSame(
            'Hebdomadaire · 9 nov. 2026 → 11 nov. 2026',
            ReportPeriod::resolve(ReportMode::Weekly, $this->today())->label(),
        );
    }
}
