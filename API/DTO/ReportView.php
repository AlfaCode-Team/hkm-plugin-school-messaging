<?php

declare(strict_types=1);

namespace Plugins\SchoolMessaging\API\DTO;

/**
 * A report's header and TOTALS, in integer cents. The line lists are not part
 * of this view: they stay in the snapshot and reach the PDF
 * (`finance_chat/report.php:37-38`).
 */
final readonly class ReportView
{
    /** @param array<string, int> $totals */
    public function __construct(
        public string $reportId,
        public string $title,
        public string $periodLabel,
        public array $totals,
    ) {}

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'report_id'    => $this->reportId,
            'title'        => $this->title,
            'period_label' => $this->periodLabel,
            'totals'       => $this->totals,
        ];
    }
}
