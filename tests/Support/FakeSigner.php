<?php

declare(strict_types=1);

namespace Plugins\SchoolMessaging\Tests\Support;

use Plugins\SchoolMessaging\Application\Contracts\FirebaseSigner;

/**
 * A signer over a KEY GENERATED FOR THIS RUN.
 *
 * The key is not a credential: it exists for the length of one PHP process, is
 * never written to disk, and signs only test tokens. What it proves is that the
 * JWT the module builds verifies against a public key — which a fixed string
 * could never show.
 */
final class FakeSigner implements FirebaseSigner
{
    /** Generated once per PHP process: a 2048-bit key per test is most of a suite's time. */
    private static ?\OpenSSLAsymmetricKey $generated = null;

    private readonly \OpenSSLAsymmetricKey $key;

    public readonly string $publicPem;

    public function __construct()
    {
        if (self::$generated === null) {
            $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);

            if ($key === false) {
                throw new \RuntimeException('openssl could not generate a test key.');
            }

            self::$generated = $key;
        }

        $this->key = self::$generated;
        $details = openssl_pkey_get_details($this->key);
        $this->publicPem = (string) ($details['key'] ?? '');
    }

    public function projectId(): string
    {
        return 'demo-project';
    }

    public function clientEmail(): string
    {
        return 'svc@demo-project.iam.gserviceaccount.com';
    }

    public function sign(string $signingInput): string
    {
        if (!openssl_sign($signingInput, $signature, $this->key, OPENSSL_ALGO_SHA256)) {
            throw new \RuntimeException('test signing failed');
        }

        return $signature;
    }
}
