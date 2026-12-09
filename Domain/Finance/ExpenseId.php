<?php

declare(strict_types=1);

namespace Plugins\SchoolMessaging\Domain\Finance;

/**
 * THE IDENTIFIER OF ONE DÉPENSE, as the chat card refers to it.
 *
 * `EXP` and twelve upper-case hex characters (`finance_chat/expense.php:21`).
 * It is validated here, before the ledger is asked, so that a malformed id is
 * a 404 from this module and never a query.
 */
final readonly class ExpenseId
{
    public const PATTERN = '/^EXP[0-9A-F]{12}$/';

    private function __construct(public string $value) {}

    public static function parse(string $raw): ?self
    {
        return preg_match(self::PATTERN, $raw) === 1 ? new self($raw) : null;
    }
}
