<?php

declare(strict_types=1);

namespace Plugins\SchoolMessaging\API\DTO;

/**
 * "Write this to that address." The receiver is an address (`T_12`), not a
 * bare id — see {@see \Plugins\SchoolMessaging\Domain\Shared\Address}.
 *
 * The text is personal data. It is marked so that a stack trace that captures
 * this constructor's arguments does not carry it.
 */
final readonly class SendMessageCommand
{
    public function __construct(
        public string $receiver,
        #[\SensitiveParameter]
        public string $text,
    ) {}
}
