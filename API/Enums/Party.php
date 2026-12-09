<?php

declare(strict_types=1);

namespace Plugins\SchoolMessaging\API\Enums;

/**
 * WHO A PARTICIPANT IS, as the chat addresses them.
 *
 * The four kinds are the four identity prefixes the legacy Firestore chat
 * already issues (`firebase/chat_users.php:25` admin, `:33` teacher, `:49`
 * parent) plus the comptable's uid from `finance_chat/_common.php:63`. The
 * prefix is the wire format: `A_`, `T_`, `P_`, `C_`.
 */
enum Party: string
{
    /** The school's direction. Its id is the school id. */
    case Admin = 'admin';

    /** A teacher. Its id is the teacher id. */
    case Teacher = 'teacher';

    /** A family. Its id is the family id. */
    case Family = 'family';

    /** A comptable — finance staff. Its id is the staff id. */
    case Comptable = 'comptable';

    public function prefix(): string
    {
        return match ($this) {
            self::Admin      => 'A',
            self::Teacher    => 'T',
            self::Family     => 'P',
            self::Comptable  => 'C',
        };
    }

    public static function fromPrefix(string $prefix): ?self
    {
        foreach (self::cases() as $case) {
            if ($case->prefix() === $prefix) {
                return $case;
            }
        }

        return null;
    }
}
