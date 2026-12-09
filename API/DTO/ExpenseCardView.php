<?php

declare(strict_types=1);

namespace Plugins\SchoolMessaging\API\DTO;

/** A dépense as its chat card shows it. Decided by the Direction elsewhere, never here. */
final readonly class ExpenseCardView
{
    /** @param array<string, scalar|null> $expense */
    public function __construct(public array $expense) {}

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return ['ok' => true, 'expense' => $this->expense];
    }
}
