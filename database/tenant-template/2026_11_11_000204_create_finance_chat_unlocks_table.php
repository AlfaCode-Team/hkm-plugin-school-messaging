<?php

declare(strict_types=1);

use AlfaCode\LetMigrate\Contract\MigrationInterface;
use AlfaCode\LetMigrate\Contract\SchemaBuilderInterface;

/**
 * THE PIN GATE'S STATE, PER PARTICIPANT — new; the legacy keeps it in the
 * PHP session.
 *
 * `finance_chat/unlock.php:31-35` counts wrong codes in `$_SESSION['fc_pin_fail']`,
 * and `:57-58` stamps `$_SESSION['fc_unlock']`. Both live in the session, so a
 * new session — a private window, another browser — starts with zero failures.
 * Five wrong codes lock one session out for five minutes; the same five-digit
 * code can then be tried again from a fresh session. The lockout protects
 * nothing a determined caller cannot reset.
 *
 * So the counter moves to the database, keyed by PARTICIPANT, not by session.
 * A five-digit code is guessable (100 000 values), and the lock has to hold
 * across every session the participant owns.
 *
 * ────────────────────────────────────────────────────────────────────────────
 * THE COLUMNS
 * ────────────────────────────────────────────────────────────────────────────
 *
 *   participant_uid   `A_<school>` or `C_<staff>` — the uid the legacy already
 *                     issues (`_common.php:63`, `:109`).
 *   failures          consecutive wrong codes since the last success or lock.
 *   locked_until      set on the failure that reaches the limit; NULL otherwise.
 *   unlocked_until    the stamp that opens the chat for a while. The legacy's
 *                     stamp lasts as long as the PHP session; there is no
 *                     session here, so it is a time window instead, and the
 *                     window is a constant in the Domain, not an env var.
 *
 * Timestamps are written by the injected clock, never defaulted by the
 * database.
 */
return new class implements MigrationInterface {
    public function up(SchemaBuilderInterface $schema): void
    {
        $schema->create('finance_chat_unlocks', function ($table): void {
            $table->string('participant_uid', 80);

            $table->unsignedInteger('failures');
            $table->dateTime('locked_until')->nullable();
            $table->dateTime('unlocked_until')->nullable();

            // One row per participant, and the upsert conflicts on it.
            $table->primary(['participant_uid'], 'pk_finance_unlock');
        });
    }

    public function down(SchemaBuilderInterface $schema): void
    {
        $schema->dropIfExists('finance_chat_unlocks');
    }
};
