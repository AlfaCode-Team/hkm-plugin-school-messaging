<?php

declare(strict_types=1);

namespace Plugins\SchoolMessaging\API\Enums;

/**
 * The Direction's decision on a dépense, as stamped on its chat card.
 *
 * Only these two values are ever written to the card
 * (`finance_chat/_firestore.php:133`). A dépense still pending has no
 * decision to stamp, so it is not a case here.
 */
enum ExpenseDecision: string
{
    case Approved = 'approved';
    case Declined = 'declined';
}
