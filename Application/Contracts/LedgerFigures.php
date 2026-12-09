<?php

declare(strict_types=1);

namespace Plugins\SchoolMessaging\Application\Contracts;

use Plugins\SchoolMessaging\Domain\Finance\Cents;

/**
 * One period's figures, as the ledger reports them.
 *
 * The four totals are what {@see \Plugins\SchoolMessaging\Domain\Finance\ReportTotals}
 * is built from. The four line lists are what the snapshot keeps for the PDF.
 * Each line is a plain array in the shape the snapshot stores; the ledger
 * adapter writes amounts as integer cents under the `usd` key.
 */
final readonly class LedgerFigures
{
    /**
     * @param list<array<string, mixed>> $payments
     * @param list<array<string, mixed>> $salaries
     * @param list<array<string, mixed>> $expenses
     * @param list<array<string, mixed>> $returns
     */
    public function __construct(
        public Cents $collected,
        public Cents $payroll,
        public Cents $expensesGross,
        public Cents $returned,
        public Cents $pending,
        public array $payments = [],
        public array $salaries = [],
        public array $expenses = [],
        public array $returns = [],
    ) {}
}
