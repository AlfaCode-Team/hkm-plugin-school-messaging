<?php

declare(strict_types=1);

namespace Plugins\SchoolMessaging\Tests\Support;

use AlfacodeTeam\PhpServicePlatform\Kernel\Ports\ClockPort;
use Plugins\SchoolMessaging\API\Exceptions\MessagingRefused;
use Plugins\SchoolMessaging\Application\Contracts\ExpenseRecord;
use Plugins\SchoolMessaging\Application\Contracts\FinanceLedger;
use Plugins\SchoolMessaging\Application\Contracts\LedgerFigures;
use Plugins\SchoolMessaging\Domain\Finance\Cents;
use Plugins\SchoolMessaging\Domain\Finance\ExpenseId;
use Plugins\SchoolMessaging\Domain\Finance\ReportPeriod;

/**
 * The ledger, as the port describes it. The figures are whatever a test puts in;
 * the module never computes a total the ledger did not give it, so a test
 * controls every number the report arrives at.
 */
final class FakeLedger implements FinanceLedger
{
    public string $schoolId = '5';

    public string $schoolName = 'Lycée Test';

    public ?LedgerFigures $figures = null;

    /** @var array<string, ExpenseRecord> */
    public array $expenses = [];

    public bool $refuse = false;

    public int $figuresCalls = 0;

    public ?ReportPeriod $lastPeriod = null;

    public function __construct(private readonly ClockPort $clock) {}

    public function timezone(): \DateTimeZone
    {
        return new \DateTimeZone('Africa/Kinshasa');
    }

    public function schoolId(): string
    {
        return $this->schoolId;
    }

    public function schoolName(): string
    {
        return $this->schoolName;
    }

    public function figures(ReportPeriod $period): LedgerFigures
    {
        $this->guard();
        $this->figuresCalls++;
        $this->lastPeriod = $period;

        return $this->figures ?? new LedgerFigures(
            Cents::of(10_000),
            Cents::of(4_000),
            Cents::of(3_000),
            Cents::of(500),
            Cents::of(250),
        );
    }

    public function expense(ExpenseId $id): ?ExpenseRecord
    {
        $this->guard();

        return $this->expenses[$id->value] ?? null;
    }

    private function guard(): void
    {
        if ($this->refuse) {
            throw MessagingRefused::unavailable('FakeLedger refuses: unbound.');
        }
    }
}
