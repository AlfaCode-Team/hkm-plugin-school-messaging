<?php

declare(strict_types=1);

namespace Plugins\SchoolMessaging\Infrastructure\Gateways;

use AlfacodeTeam\PhpServicePlatform\Kernel\Exceptions\GatewayException;
use AlfacodeTeam\PhpServicePlatform\Kernel\Ports\ClockPort;
use AlfacodeTeam\PhpServicePlatform\Kernel\Ports\HttpClientPort;
use Plugins\SchoolMessaging\API\Exceptions\MessagingRefused;
use Plugins\SchoolMessaging\Application\Contracts\FirebaseSigner;

/**
 * The Firebase Auth and Firestore REST surface the finance chat uses.
 *
 * ════════════════════════════════════════════════════════════════════════════
 * A GATEWAY: OUTBOUND HTTP ONLY, NO DATABASE, NO SERVICE
 * ════════════════════════════════════════════════════════════════════════════
 *
 * Firebase has no PHP SDK in this codebase, so the vendor is reached over HTTP
 * through the kernel's {@see HttpClientPort} — never a concrete client
 * (`GuardrailsTest`). The key is used only through {@see FirebaseSigner}.
 *
 * ════════════════════════════════════════════════════════════════════════════
 * EVERY VENDOR FAILURE BECOMES A GatewayException, AND NONE CARRIES A BODY
 * ════════════════════════════════════════════════════════════════════════════
 *
 * `HttpClientResponse::throw()` copies the first 500 bytes of the response body
 * into the exception's context. Firestore's error bodies are not guaranteed to
 * be free of the field values that were in the request, so this class checks
 * the status itself and throws with the STATUS only.
 *
 * ════════════════════════════════════════════════════════════════════════════
 * NO TOKEN CACHE ON DISK
 * ════════════════════════════════════════════════════════════════════════════
 *
 * The legacy caches the OAuth access token in `sys_get_temp_dir()`
 * (`_firestore.php:52-54`, `:67`), world-readable on a shared host, for an
 * hour. This gateway fetches a fresh token per call. The cost is one round trip
 * per dépense card; the benefit is that no bearer credential is ever written
 * to a file. A project that wants the cache holds it in the CachePort.
 */
final readonly class FirestoreChatGateway
{
    private const TOKEN_URI      = 'https://oauth2.googleapis.com/token';
    private const DATASTORE      = 'https://www.googleapis.com/auth/datastore';
    private const IDENTITY_AUD   = 'https://identitytoolkit.googleapis.com/google.identity.identitytoolkit.v1.IdentityToolkit';
    private const FIRESTORE_ROOT = 'https://firestore.googleapis.com/v1';
    private const TIMEOUT        = 12;
    private const CONNECT        = 6;

    public function __construct(
        private ?HttpClientPort $http,
        private FirebaseSigner $signer,
        private ClockPort $clock,
    ) {}

    /**
     * A custom token (RS256 JWT, one hour) for the Firebase client to sign in
     * with. The claims are the ones the Firestore rules read
     * (`firebase/firestore.rules:52-54`: `fc`, `school_id`, and `role` on the
     * comptable and the Direction).
     *
     * THE CLAIM NAME `school_id` IS SPELLED HERE AND ONLY HERE. It is a claim
     * the external rules read, not a column, and no query in this module filters
     * on it. `GuardrailsTest` allows this one literal and no other.
     *
     * @throws MessagingRefused when no signer is bound
     */
    public function customToken(string $uid, string $role, string $schoolId): string
    {
        $now   = $this->clock->timestamp();
        $email = $this->signer->clientEmail();

        return $this->signed(
            ['alg' => 'RS256', 'typ' => 'JWT'],
            [
                'iss'    => $email,
                'sub'    => $email,
                'aud'    => self::IDENTITY_AUD,
                'iat'    => $now,
                'exp'    => $now + 3600,
                'uid'    => $uid,
                'claims' => ['role' => $role, 'school_id' => $schoolId, 'fc' => 1],
            ],
        );
    }

    /**
     * Create the « demande de dépense » card, as the comptable who recorded it.
     *
     * The document id is deterministic (`exp_<id>`), so a later decision finds it
     * without a query (`_firestore.php:27-30`).
     *
     * @throws GatewayException on any vendor failure
     */
    public function postExpenseCard(
        string $schoolId,
        string $expenseId,
        string $label,
        string $senderUid,
        string $senderName,
    ): void {
        $this->guarded(function () use ($schoolId, $expenseId, $label, $senderUid, $senderName): void {
            $token = $this->accessToken();
            $now   = $this->clock->now()->setTimezone(new \DateTimeZone('UTC'));

            $url = $this->documentsUrl()
                . '/finance_chats/' . rawurlencode($schoolId) . '/messages'
                . '?documentId=' . rawurlencode(self::cardId($expenseId));

            $status = $this->send('POST', $url, [
                'fields' => [
                    'type'        => $this->value('expense'),
                    'expense'     => $this->value(['expense_id' => $expenseId, 'label' => mb_substr($label, 0, 120)]),
                    'sender_uid'  => $this->value($senderUid),
                    'sender_role' => $this->value('comptable'),
                    'sender_name' => $this->value(mb_substr($senderName !== '' ? $senderName : 'Comptable', 0, 190)),
                    'time'        => $this->value($now),
                    'seen_by'     => $this->value([$senderUid]),
                ],
            ], $token);

            if ($status < 200 || $status >= 300) {
                throw $this->refusedWith($status);
            }
        });
    }

    /**
     * Stamp an existing card with the Direction's decision. Returns false when no
     * card exists — a dépense recorded before the feature has none, and that is
     * not an error (`_firestore.php:144`).
     *
     * @throws GatewayException on any vendor failure other than "no such card"
     */
    public function stampDecision(string $schoolId, string $expenseId, string $status, string $byName, \DateTimeImmutable $at): bool
    {
        return $this->guarded(function () use ($schoolId, $expenseId, $status, $byName, $at): bool {
            $token = $this->accessToken();

            $url = $this->documentsUrl()
                . '/finance_chats/' . rawurlencode($schoolId) . '/messages/' . rawurlencode(self::cardId($expenseId))
                . '?updateMask.fieldPaths=decision&currentDocument.exists=true';

            $code = $this->send('PATCH', $url, [
                'fields' => [
                    'decision' => $this->value([
                        'status'  => $status,
                        'by_name' => mb_substr($byName, 0, 190),
                        'at'      => $at->setTimezone(new \DateTimeZone('UTC')),
                    ]),
                ],
            ], $token);

            if ($code === 404 || $code === 400) {
                return false;
            }

            if ($code < 200 || $code >= 300) {
                throw $this->refusedWith($code);
            }

            return true;
        });
    }

    /** The message document id of an expense card. */
    public static function cardId(string $expenseId): string
    {
        return 'exp_' . preg_replace('/[^A-Za-z0-9_-]/', '', $expenseId);
    }

    /** @param array<string, mixed> $header @param array<string, mixed> $payload */
    private function signed(array $header, array $payload): string
    {
        $input = self::b64url((string) json_encode($header))
            . '.' . self::b64url((string) json_encode($payload, JSON_UNESCAPED_SLASHES));

        return $input . '.' . self::b64url($this->signer->sign($input));
    }

    /**
     * OAuth2 access token by the JWT-bearer grant, scoped to Datastore.
     *
     * @throws GatewayException when the exchange is refused
     */
    private function accessToken(): string
    {
        $now = $this->clock->timestamp();

        $assertion = $this->signed(
            ['alg' => 'RS256', 'typ' => 'JWT'],
            [
                'iss'   => $this->signer->clientEmail(),
                'scope' => self::DATASTORE,
                'aud'   => self::TOKEN_URI,
                'iat'   => $now,
                'exp'   => $now + 3600,
            ],
        );

        $response = $this->client()->request('POST', self::TOKEN_URI, [
            'form'            => [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion'  => $assertion,
            ],
            'timeout'         => self::TIMEOUT,
            'connect_timeout' => self::CONNECT,
        ]);

        $json = $response->json();

        if (!is_array($json) || !is_string($json['access_token'] ?? null)) {
            throw $this->refusedWith($response->status());
        }

        return $json['access_token'];
    }

    /**
     * @param array<string, mixed> $body
     * @return int the HTTP status
     */
    private function send(string $method, string $url, #[\SensitiveParameter] array $body, #[\SensitiveParameter] string $token): int
    {
        return $this->client()->request($method, $url, [
            'headers'         => ['Authorization' => 'Bearer ' . $token],
            'json'            => $body,
            'timeout'         => self::TIMEOUT,
            'connect_timeout' => self::CONNECT,
        ])->status();
    }

    private function client(): HttpClientPort
    {
        return $this->http ?? throw MessagingRefused::unavailable(
            'Le client HTTP n’est pas branché : la messagerie financière ne peut pas joindre Firebase.',
        );
    }

    private function documentsUrl(): string
    {
        return self::FIRESTORE_ROOT . '/projects/' . rawurlencode($this->signer->projectId())
            . '/databases/(default)/documents';
    }

    /** PHP value → Firestore REST value. `DateTimeInterface` becomes a timestamp. */
    private function value(mixed $v): array
    {
        return match (true) {
            $v === null                     => ['nullValue' => null],
            is_bool($v)                     => ['booleanValue' => $v],
            is_int($v)                      => ['integerValue' => (string) $v],
            is_float($v)                    => ['doubleValue' => $v],
            $v instanceof \DateTimeInterface => ['timestampValue' => $v->format('Y-m-d\TH:i:s.u\Z')],
            is_array($v) && ($v === [] || array_is_list($v)) => ['arrayValue' => ['values' => array_map(fn (mixed $x): array => $this->value($x), $v)]],
            is_array($v)                    => ['mapValue' => ['fields' => array_map(fn (mixed $x): array => $this->value($x), $v)]],
            default                         => ['stringValue' => (string) $v],
        };
    }

    /**
     * Run a vendor call and translate anything it throws, except the module's own
     * refusals, into a GatewayException with no body in it.
     *
     * @template T
     * @param callable(): T $call
     * @return T
     */
    private function guarded(callable $call): mixed
    {
        try {
            return $call();
        } catch (MessagingRefused $e) {
            throw $e;
        } catch (GatewayException $e) {
            throw $e;
        } catch (\Throwable $e) {
            throw new GatewayException(
                'Firebase est injoignable ou a refusé la requête.',
                layer: 'gateway.firestore',
                context: [],
                previous: $e,
            );
        }
    }

    /** A GatewayException carrying the STATUS, never the body. */
    private function refusedWith(int $status): GatewayException
    {
        return new GatewayException(
            "Firebase a répondu HTTP {$status}.",
            layer: 'gateway.firestore',
            context: ['status' => $status],
        );
    }

    private static function b64url(string $bin): string
    {
        return rtrim(strtr(base64_encode($bin), '+/', '-_'), '=');
    }
}
