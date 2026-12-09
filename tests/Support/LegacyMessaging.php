<?php

declare(strict_types=1);

namespace Plugins\SchoolMessaging\Tests\Support;

/**
 * THE LEGACY TREE AS AN ORACLE, for the messaging port.
 *
 * Every claim a docblock makes about a legacy file is a claim about a file on
 * disk, and a claim about a file is checkable. So a docblock that cites
 * `unlock.php:32` FAILS a test if the line stops saying what the docblock says.
 *
 * SKIPS rather than fails when the legacy tree is absent, so this plugin is
 * testable in a checkout with nothing beside it.
 */
final class LegacyMessaging
{
    public const ROOT = '/Users/user/Documents/HKMCODE/PROJECTS/ElimuSystem';

    /** Basename → path under the legacy root. Every file a docblock cites. */
    private const FILES = [
        'send_message.php'      => 'public/messaging/send_message.php',
        'get_messages.php'      => 'public/messaging/get_messages.php',
        'clear_unread.php'      => 'public/messaging/clear_unread.php',
        'get_total_unread.php'  => 'public/messaging/get_total_unread.php',
        'get_recipients.php'    => 'public/messaging/get_recipients.php',
        'report.php'            => 'public/finance_chat/report.php',
        'expense.php'           => 'public/finance_chat/expense.php',
        'unlock.php'            => 'public/finance_chat/unlock.php',
        'token.php'             => 'public/finance_chat/token.php',
        '_common.php'           => 'public/finance_chat/_common.php',
        '_firestore.php'        => 'public/finance_chat/_firestore.php',
        'notify_message.php'    => 'public/firebase/notify_message.php',
        'chat_users.php'        => 'public/firebase/chat_users.php',
        'chat.php'              => 'public/firebase/chat.php',
        'message.php'           => 'public/messaging/message.php',
        'message_phone.php'     => 'public/messaging/message_phone.php',
        'test.php'              => 'public/messaging/test.php',
        'report_pdf.php'        => 'public/finance_chat/report_pdf.php',
        'firestore.rules'       => 'firebase/firestore.rules',
        'school_pin.php'        => 'public/school_pin.php',
        'staff_pin.php'         => 'public/staff_pin.php',
    ];

    public static function available(): bool
    {
        return is_dir(self::ROOT . '/public');
    }

    /** The text of one line (1-based), or null when the file or line does not exist. */
    public static function line(string $reference, int $line): ?string
    {
        $base = basename($reference);

        if (!isset(self::FILES[$base])) {
            return null;
        }

        $path = self::ROOT . '/' . self::FILES[$base];

        if (!is_file($path)) {
            return null;
        }

        $lines = file($path, FILE_IGNORE_NEW_LINES);

        return $lines === false ? null : ($lines[$line - 1] ?? null);
    }

    public static function exists(string $reference): bool
    {
        return isset(self::FILES[basename($reference)])
            && is_file(self::ROOT . '/' . self::FILES[basename($reference)]);
    }
}
