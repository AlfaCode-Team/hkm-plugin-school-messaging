<?php

declare(strict_types=1);

namespace Plugins\SchoolMessaging\API\Enums;

/**
 * The four ways a finance report chooses its period.
 *
 * `report.php:47-48` checks the same four strings in PHP and nowhere else.
 * `daily`, `weekly` and `monthly` end TODAY; `custom` takes two dates.
 */
enum ReportMode: string
{
    case Daily = 'daily';
    case Weekly = 'weekly';
    case Monthly = 'monthly';
    case Custom = 'custom';
}
