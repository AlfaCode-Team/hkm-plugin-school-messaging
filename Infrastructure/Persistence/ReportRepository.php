<?php

declare(strict_types=1);

namespace Plugins\SchoolMessaging\Infrastructure\Persistence;

use AlfacodeTeam\PhpServicePlatform\Kernel\Exceptions\RepositoryException;
use AlfacodeTeam\PhpServicePlatform\Kernel\Ports\DatabasePort;
use Plugins\SchoolMessaging\Domain\Finance\ReportId;

/**
 * `finance_chat_reports` — immutable snapshots, one row per report.
 *
 * THERE IS NO UPDATE AND NO DELETE IN THIS CLASS, and `GuardrailsTest` fails if
 * one is added. A report is what the Direction read; changing it afterwards
 * would make the chat card and the PDF disagree with what was sent, which is
 * the one thing the snapshot exists to prevent (`report.php:7-9`).
 */
final readonly class ReportRepository
{
    public function __construct(private DatabasePort $db) {}

    /** @param array<string, scalar|null> $row the columns of the table, minus `id` */
    public function insert(array $row): void
    {
        $this->run(
            'INSERT INTO finance_chat_reports '
            . '(report_id, mode, date_from, date_to, created_by_uid, created_by_name, totals_json, snapshot, created_at) '
            . 'VALUES (:report_id, :mode, :date_from, :date_to, :created_by_uid, :created_by_name, :totals_json, :snapshot, :created_at)',
            $row,
            'insert',
            execute: true,
        );
    }

    /** @return array<string, mixed>|null */
    public function find(ReportId $id): ?array
    {
        $rows = $this->run(
            'SELECT report_id, mode, date_from, date_to, created_by_name, totals_json, snapshot, created_at '
            . 'FROM finance_chat_reports WHERE report_id = :report_id',
            ['report_id' => $id->value],
            'find',
        );

        return $rows[0] ?? null;
    }

    /** Rows whose id is not in report form — none should exist. */
    public function countMalformedIds(): int
    {
        $rows = $this->run(
            "SELECT COUNT(*) AS n FROM finance_chat_reports WHERE LENGTH(report_id) <> 22 OR report_id NOT LIKE 'FR%'",
            [],
            'countMalformedIds',
        );

        return (int) ($rows[0]['n'] ?? 0);
    }

    /** @return list<array<string, mixed>>|int */
    private function run(string $sql, array $params, string $what, bool $execute = false): array|int
    {
        try {
            return $execute ? $this->db->execute($sql, $params) : $this->db->query($sql, $params);
        } catch (\PDOException $e) {
            throw new RepositoryException(
                "Échec de l'opération [{$what}] sur les rapports financiers.",
                layer: 'repository.finance_chat_reports',
                context: ['operation' => $what],
                previous: $e,
            );
        }
    }
}
