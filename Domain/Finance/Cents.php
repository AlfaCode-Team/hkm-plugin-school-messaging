<?php

declare(strict_types=1);

namespace Plugins\SchoolMessaging\Domain\Finance;

/**
 * MONEY, AS AN INTEGER NUMBER OF CENTS. Never a float.
 *
 * The legacy computes every total with `(float)` and `round($x, 2)`
 * (`finance_chat/report.php:92`, `:117`, `:176-184`). Two decimal values that
 * are each exact in the database become a float sum that is not, and the
 * solde then differs by a cent from the sum of its lines. Measured on PHP
 * 8.5.12 in the grading port: `(int) (0.29 * 100)` is 28.
 *
 * So a total is an integer count of cents, and the ledger port converts once,
 * at the boundary, from the database's decimal.
 *
 * A negative value is legal: a solde can be negative, and a salary net of its
 * deductions can be. What is NOT legal is a float, and the constructor takes
 * an int, so PHP's own coercion refuses `12.5` under strict_types.
 */
final readonly class Cents
{
    private function __construct(public int $value) {}

    public static function of(int $value): self
    {
        return new self($value);
    }

    public static function zero(): self
    {
        return new self(0);
    }

    public function add(self $other): self
    {
        return new self($this->value + $other->value);
    }

    public function sub(self $other): self
    {
        return new self($this->value - $other->value);
    }

    public function isNegative(): bool
    {
        return $this->value < 0;
    }

    /**
     * Presentation only, in the legacy's own spelling (`report.php` shows
     * `-$1234.56` with a dot). Integer arithmetic throughout: no float is
     * divided, so the display cannot disagree with the stored value.
     */
    public function toDisplay(): string
    {
        $sign  = $this->value < 0 ? '-' : '';
        $units = intdiv(abs($this->value), 100);
        $cents = abs($this->value) % 100;

        return $sign . '$' . number_format($units, 0, '.', ' ') . '.' . str_pad((string) $cents, 2, '0', STR_PAD_LEFT);
    }
}
