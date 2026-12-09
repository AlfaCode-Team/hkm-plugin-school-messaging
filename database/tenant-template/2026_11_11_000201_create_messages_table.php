<?php

declare(strict_types=1);

use AlfaCode\LetMigrate\Contract\MigrationInterface;
use AlfaCode\LetMigrate\Contract\SchemaBuilderInterface;

/**
 * ONE INTERNAL MESSAGE — ported from `messages`, which has no DDL anywhere.
 *
 * The legacy writes four columns and reads the same four
 * (`public/messaging/send_message.php:29`, `get_messages.php:20`):
 *
 *     sender_id, receiver_id, text_message, created_at
 *
 * plus the auto-increment key that nothing names. `text_message` is renamed
 * `body`, because the column is not a message's text in any other sense and
 * the port says what it stores. Everything else keeps the legacy name so a
 * migration of the rows is a column rename and nothing more.
 *
 * ════════════════════════════════════════════════════════════════════════════
 * THE IDS ARE PREFIXED, AND THE LEGACY CANNOT BE
 * ════════════════════════════════════════════════════════════════════════════
 *
 * `sender_id` and `receiver_id` hold a `school_id`, a `teacher_id` or a
 * `family_id`, with NO column saying which. `send_message.php:6-11` takes the
 * first session marker that is set, and `get_recipients.php:21` and `:32` build the
 * admin view from teachers and families with `CAST(... AS CHAR)` — which is a
 * tell: the two id spaces were never kept apart. A numeric teacher 5 and a
 * school 5 are the same row to every query.
 *
 * So the port stores an ADDRESS: `T_5`, `P_689ec97ace23c`, `A_<school>`,
 * `C_<staff>` — the prefixes the Firestore chat already uses
 * (`firebase/chat_users.php:25`, `:33`, `:49`). A legacy row cannot be
 * re-addressed mechanically; {@see \Plugins\SchoolMessaging\Infrastructure\Persistence\DataQualityRepository}
 * counts the ones that are not in address form, which is how an importer
 * knows which rows it has to resolve by hand.
 *
 * ════════════════════════════════════════════════════════════════════════════
 * NO DATABASE CLOCK
 * ════════════════════════════════════════════════════════════════════════════
 *
 * `created_at` has NO default. The legacy's `NOW()` (`send_message.php:29`)
 * reads the DATABASE's clock, which runs on school time, while every other
 * timestamp in the platform is written by the injected `ClockPort`. The
 * service writes this column, so a test can freeze it.
 *
 * ════════════════════════════════════════════════════════════════════════════
 * THE BODY IS BOUNDED, AND THE LEGACY DID NOT BOUND IT
 * ════════════════════════════════════════════════════════════════════════════
 *
 * The legacy has no length check at all (`send_message.php:18`: a trim and
 * nothing else). The Firestore chat caps a text at 4000 characters
 * (`firebase/firestore.rules:104`), so the MySQL column is `text`, which holds
 * 65 535 bytes — comfortably more than 4000 UTF-8 characters.
 */
return new class implements MigrationInterface {
    public function up(SchemaBuilderInterface $schema): void
    {
        $schema->create('messages', function ($table): void {
            $table->id();

            // `T_<teacher>`, `P_<family>`, `A_<school>`, `C_<staff>`. See the
            // class docblock: a bare id is not an address.
            $table->string('sender_id', 64);
            $table->string('receiver_id', 64);

            // `text_message` in the legacy. Trimmed, non-empty, at most 4000
            // characters — enforced by {@see \Plugins\SchoolMessaging\Domain\Messaging\Body}
            // before it reaches here.
            $table->text('body');

            // Written by the injected clock. NO DEFAULT — see above.
            $table->dateTime('created_at');

            // "Every message in one direction between two addresses, oldest
            // first" — the conversation read, in both directions.
            $table->index(['sender_id', 'receiver_id', 'created_at'], 'idx_messages_pair');
            $table->index(['receiver_id', 'sender_id', 'created_at'], 'idx_messages_pair_rev');
        });
    }

    public function down(SchemaBuilderInterface $schema): void
    {
        $schema->dropIfExists('messages');
    }
};
