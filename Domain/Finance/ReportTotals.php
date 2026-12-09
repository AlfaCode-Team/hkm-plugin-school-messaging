<?php

declare(strict_types=1);

namespace Plugins\SchoolMessaging\Domain\Finance;

/**
 * THE FOUR FIGURES A REPORT IS BUILT ON, and the two derived from them.
 *
 * Figures follow `accounter/api/_expense_lib.php` `exp_treasury()` as the
 * legacy states it (`report.php:14-18`):
 *
 *   collected  payments not deleted, cancelled or trashed
 *   payroll    salaries: payment + bonus + remboursement − deduction
 *   dépenses   APPROVED live expenses, net of the money returned
 *   solde      collected − payroll − net dépenses
 *
 * THE ROUNDING IS THE LEDGER'S, NOT OURS. The ledger port returns each figure
 * already in cents (its own rounding of the decimal column), and this class
 * only adds and subtracts integers. So the solde is exact: it equals the
 * arithmetic of the four lines printed beside it, with no cent lost to a
 * float.
 */
final readonly class ReportTotals
{
    public function __construct(
        public Cents $collected,
        public Cents $payroll,
        public Cents $expensesGross,
        public Cents $returned,
        public Cents $expensesNet,
        public Cents $solde,
        public Cents $pending,
    ) {}

    /**
     * `report.php:176-186`: net = gross − returned; solde = collected − payroll − net.
     */
    public static function of(Cents $collected, Cents $payroll, Cents $expensesGross, Cents $returned, Cents $pending): self
    {
        $expensesNet = $expensesGross->sub($returned);
        $solde       = $collected->sub($payroll)->sub($expensesNet);

        return new self($collected, $payroll, $expensesGross, $returned, $expensesNet, $solde, $pending);
    }

    /** @return array<string, int> every figure in integer cents */
    public function toArray(): array
    {
        return [
            'collected'      => $this->collected->value,
            'payroll'        => $this->payroll->value,
            'expenses_gross' => $this->expensesGross->value,
            'returns'        => $this->returned->value,
            'expenses_net'   => $this->expensesNet->value,
            'solde'          => $this->solde->value,
            'pending'        => $this->pending->value,
        ];
    }
}
