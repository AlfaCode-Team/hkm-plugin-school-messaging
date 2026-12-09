<?php

declare(strict_types=1);

use AlfaCode\LetMigrate\Contract\MigrationInterface;
use AlfaCode\LetMigrate\Contract\SchemaBuilderInterface;

/**
 * THE UNREAD MARKER — ported from `mssg_meta`, which has no DDL anywhere.
 *
 * The legacy inserts ONE row per message sent (`send_message.php:33`) and
 * counts the rows addressed to a user (`get_total_unread.php:15`). It never
 * reads `sender_id` and `receiver_id` for anything but that count and the
 * per-sender count in `get_recipients.php:118-122`, and it clears a
 * CONVERSATION at once, not a message (`clear_unread.php:19-21`):
 *
 *     DELETE FROM mssg_meta WHERE sender_id = ? AND receiver_id = ?
 *
 * So this table is a counter with a sender and a receiver, and it is kept
 * that way. There is deliberately NO `message_id` column: a per-message
 * marker would mean "read one message" is a state the client can reach, and
 * the legacy never offered it.
 *
 * It is written in the SAME transaction as the message it marks. The legacy
 * issues the two INSERTs separately (`send_message.php:29` then `:33`), so a
 * failure between them leaves a message nobody is told about, or a marker with
 * no message behind it.
 *
 * No timestamp. The legacy has none, and nothing here needs one.
 */
return new class implements MigrationInterface {
    public function up(SchemaBuilderInterface $schema): void
    {
        $schema->create('mssg_meta', function ($table): void {
            $table->id();

            $table->string('sender_id', 64);
            $table->string('receiver_id', 64);

            // "How many unread from this sender, for this receiver" — the
            // count behind the badge on every recipient row.
            $table->index(['receiver_id', 'sender_id'], 'idx_mssg_meta_receiver');
        });
    }

    public function down(SchemaBuilderInterface $schema): void
    {
        $schema->dropIfExists('mssg_meta');
    }
};
