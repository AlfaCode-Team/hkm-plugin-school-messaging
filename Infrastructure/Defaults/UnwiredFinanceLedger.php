<?php

declare(strict_types=1);

namespace Plugins\SchoolMessaging\Infrastructure\Defaults;

use Plugins\SchoolMessaging\API\Exceptions\MessagingRefused;
use Plugins\SchoolMessaging\Application\Contracts\FinanceLedger;
use Plugins\SchoolMessaging\Application\Contracts\LedgerFigures;
use Plugins\SchoolMessaging\Application\Contracts\ExpenseRecord;
use Plugins\SchoolMessaging\Domain\Finance\ExpenseId;
use Plugins\SchoolMessaging\Domain\Finance\ReportPeriod;

/**
 * The default {@see FinanceLedger}: it REFUSES with 503.
 *
 * A report of zeros would be read by a Direction as a school with no income.
 * There is no honest figure to return until the ledger is bound.
 */
final readonly class UnwiredFinanceLedger implements FinanceLedger
{
    public function timezone(): \DateTimeZone
    {
        throw $this->unbound();
    }

    public function schoolId(): string
    {
        throw $this->unbound();
    }

    public function schoolName(): string
    {
        throw $this->unbound();
    }

    public function figures(ReportPeriod $period): LedgerFigures
    {
        throw $this->unbound();
    }

    public function expense(ExpenseId $id): ?ExpenseRecord
    {
        throw $this->unbound();
    }

    private function unbound(): MessagingRefused
    {
        return MessagingRefused::unavailable(
            'Le grand livre (paiements, salaires, dépenses) n’est pas branché sur ce projet.',
        );
    }
}
