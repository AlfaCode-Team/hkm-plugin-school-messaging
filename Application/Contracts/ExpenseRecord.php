<?php

declare(strict_types=1);

namespace Plugins\SchoolMessaging\Application\Contracts;

/**
 * One dépense, as its chat card shows it (`finance_chat/expense.php:48-68`).
 *
 * Plain fields, already formatted by the ledger for display where the legacy
 * formatted them (dates as `d/m/Y`). Amounts are integer cents in the
 * expense's own currency and in USD.
 */
final readonly class ExpenseRecord
{
    /** @param array<string, scalar|null> $fields */
    public function __construct(
        public string $expenseId,
        public array $fields,
    ) {}

    /** @return array<string, scalar|null> */
    public function toArray(): array
    {
        return ['expense_id' => $this->expenseId] + $this->fields;
    }
}
