<?php

declare(strict_types=1);

namespace Plugins\SchoolMessaging\API\DTO;

use Plugins\SchoolMessaging\API\Enums\ReportMode;

/** "Build a report for this period." `from` and `to` are read only for `custom`. */
final readonly class GenerateReportCommand
{
    public function __construct(
        public ReportMode $mode,
        public ?string $from = null,
        public ?string $to = null,
    ) {}
}
