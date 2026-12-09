<?php

declare(strict_types=1);

namespace Plugins\SchoolMessaging\Application\Contracts;

use Plugins\SchoolMessaging\Domain\Finance\ExpenseId;
use Plugins\SchoolMessaging\Domain\Finance\ReportPeriod;

/**
 * THE FIGURES — payments, salaries, dépenses, returns — owned by `school.fees`,
 * `school.payroll` and `school.expenses`.
 *
 * ════════════════════════════════════════════════════════════════════════════
 * THE MESSAGING MODULE DOES NOT OWN A SINGLE AMOUNT
 * ════════════════════════════════════════════════════════════════════════════
 *
 * The legacy report reads `payments`, `salaries`, `expenses` and
 * `expense_returns` directly (`finance_chat/report.php:74-170`), and the
 * dépense card reads `expenses` (`expense.php:25-38`). Those tables are the
 * ledger, and a ledger has one owner. A messaging module that joins into it is
 * a second definition of "collected", which is how two reports disagree.
 *
 * So the port answers with the four totals and their lines, already in integer
 * cents, and the period is decided by this module from the school's own
 * calendar.
 *
 * ════════════════════════════════════════════════════════════════════════════
 * THE DEFAULT REFUSES (503)
 * ════════════════════════════════════════════════════════════════════════════
 *
 * A report with no figures would be a report of zeros, and a Direction that
 * saw "solde 0.00" would believe it. The default throws instead.
 */
interface FinanceLedger
{
    /** The school's own timezone. "Today" for a report is the day THERE. */
    public function timezone(): \DateTimeZone;

    /** The school's identifier — the path segment of its chat, and the `school_id` claim. */
    public function schoolId(): string;

    /** The school's display name, for the report header. Empty when unknown. */
    public function schoolName(): string;

    /** Every figure for one period, already converted to integer cents. */
    public function figures(ReportPeriod $period): LedgerFigures;

    /** One dépense for its card, or null when it does not exist or was trashed. */
    public function expense(ExpenseId $id): ?ExpenseRecord;
}
