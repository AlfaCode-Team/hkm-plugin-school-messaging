<?php

declare(strict_types=1);

use AlfaCode\LetMigrate\Contract\MigrationInterface;
use AlfaCode\LetMigrate\Contract\SchemaBuilderInterface;

/**
 * ONE IMMUTABLE FINANCE REPORT SNAPSHOT — ported from `finance_chat_reports`.
 *
 * The legacy has NO migration for this table. It creates it itself, on first
 * use, from PHP (`public/finance_chat/_common.php:144-159`, guarded by a
 * process-static flag at `:142`). That is the only DDL the table ever had,
 * and it is reproduced below column for column — with the exception named in
 * the next section.
 *
 *     report_id, school_id, mode, date_from, date_to, created_by_uid,
 *     created_by_name, totals_json, snapshot, created_at, id
 *
 * ════════════════════════════════════════════════════════════════════════════
 * NO `school_id` COLUMN
 * ════════════════════════════════════════════════════════════════════════════
 *
 * The legacy carries a school on every row and filters on it
 * (`_common.php:168`). One school per DATABASE: a report row exists only in
 * the database of the school that produced it, so the column is a filter
 * somebody can forget and nothing else. {@see GuardrailsTest} forbids it.
 *
 * ════════════════════════════════════════════════════════════════════════════
 * IMMUTABLE, AND THE CODE HAS NO WAY TO CHANGE IT
 * ════════════════════════════════════════════════════════════════════════════
 *
 * The chat message carries only the report id, and what the Direction previews
 * and exports must be exactly what was sent, even after the ledger moves on
 * (`report.php:7-9`). So the repository has no update and no delete, and a
 * guardrail pins that.
 *
 * `created_at` has no default: it is written by the injected clock, as every
 * other timestamp in this plugin is.
 *
 * The amounts in `totals_json` are INTEGER CENTS. The legacy stores floats
 * (`report.php:92`, `:177`), so a snapshot written by the old code is read back
 * as `12.5` where the port would read `1250`. Imported rows are converted once
 * by the importer; see docs/PORT.md.
 */
return new class implements MigrationInterface {
    public function up(SchemaBuilderInterface $schema): void
    {
        $schema->create('finance_chat_reports', function ($table): void {
            $table->id();

            // `FR` followed by 20 lower-case hex characters. The legacy's own
            // pattern (`_common.php:166`) is what a report id is checked against.
            $table->string('report_id', 40);

            // 'daily' | 'weekly' | 'monthly' | 'custom'. Free text in the legacy
            // (`report.php:47-48` checks the set in PHP); a closed set in the
            // database would have to change with the PHP enum.
            $table->string('mode', 12);

            $table->date('date_from');
            $table->date('date_to');

            // `C_<staff>` for the comptable who generated it. Only the comptable
            // may generate (`report.php:45`), so there is no other author.
            $table->string('created_by_uid', 80);
            $table->string('created_by_name', 190);

            // The totals, without the line lists — what `view` serves
            // (`report.php:38`) and what a chat card shows.
            $table->text('totals_json');

            // The full snapshot: totals AND every payment, salary, expense and
            // return the period contained. A PDF renders from this, so the
            // document always matches the chat card.
            $table->mediumText('snapshot');

            $table->dateTime('created_at');

            // One report, one row. An id collision would overwrite a snapshot a
            // Direction has already read, so the database refuses it.
            $table->unique(['report_id'], 'uq_finance_report_id');

            // "Newest first" for an admin list, if one is built.
            $table->index(['created_at'], 'idx_finance_report_created');
        });
    }

    public function down(SchemaBuilderInterface $schema): void
    {
        $schema->dropIfExists('finance_chat_reports');
    }
};
