<?php

declare(strict_types=1);

namespace Plugins\SchoolMessaging\API\DTO;

/**
 * A Firebase custom token for the signed-in finance participant, and who they
 * are on the chat. The token is a CREDENTIAL — it is returned once, to the
 * same origin, and never logged. See `Domain\Shared\SameOrigin`.
 */
final readonly class ChatTokenView
{
    /**
     * @param array{uid: string, role: string, name: string} $me
     * @param array{uid: string, role: string, name: string}|null $peer
     */
    public function __construct(
        #[\SensitiveParameter]
        public string $token,
        public array $me,
        public ?array $peer,
        public string $school,
    ) {}

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'ok'        => true,
            'token'     => $this->token,
            'me'        => $this->me,
            'peer'      => $this->peer,
            'school'    => $this->school,
        ];
    }
}
