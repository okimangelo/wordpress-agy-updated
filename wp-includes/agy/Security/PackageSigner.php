<?php

declare(strict_types=1);

namespace WordPress\Agy\Security;

use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use SplFileInfo;

/**
 * Cryptographic Package Signing & Trust Store (Upgrade 1).
 *
 * Uses Ed25519 via ext-sodium when available, with a deterministic HMAC-SHA256
 * fallback for minimal CLI environments without ext-sodium enabled.
 */
final class PackageSigner
{
    /** @var array<string, array{algorithm: string, key: string}> keyId => trusted key metadata */
    private array $trustStore = [];

    /**
     * Generate a signing key pair (Ed25519 if ext-sodium is loaded, else HMAC-SHA256).
     *
     * @return array{algorithm: string, public_key: string, secret_key: string}
     */
    public function generateKeyPair(): array
    {
        if (function_exists('sodium_crypto_sign_keypair')) {
            $pair = \sodium_crypto_sign_keypair();
            return [
                'algorithm'  => 'ed25519',
                'public_key' => base64_encode(\sodium_crypto_sign_publickey($pair)),
                'secret_key' => base64_encode(\sodium_crypto_sign_secretkey($pair)),
            ];
        }

        $secret = random_bytes(32);
        return [
            'algorithm'  => 'hmac-sha256',
            'public_key' => base64_encode($secret),
            'secret_key' => base64_encode($secret),
        ];
    }

    /**
     * Register a trusted signing key in the trust store.
     */
    public function trustKey(string $keyId, string $publicKeyBase64, string $algorithm = 'ed25519'): void
    {
        $this->trustStore[$keyId] = [
            'algorithm' => $algorithm,
            'key'       => $publicKeyBase64,
        ];
    }

    /**
     * Compute a deterministic SHA-256 Merkle-like digest of all files in a directory.
     */
    public function hashDirectory(string $directory): string
    {
        if (!is_dir($directory)) {
            throw new RuntimeException(sprintf('Directory not found: %s', $directory));
        }

        $base   = realpath($directory) ?: $directory;
        $hashes = [];

        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($base, RecursiveDirectoryIterator::SKIP_DOTS)
        );

        /** @var SplFileInfo $file */
        foreach ($iterator as $file) {
            if (!$file->isFile()) {
                continue;
            }
            $relative = str_replace('\\', '/', substr($file->getPathname(), strlen($base) + 1));
            if ($relative === 'SIGNATURE.json') {
                continue;
            }
            $hashes[$relative] = hash_file('sha256', $file->getPathname());
        }

        ksort($hashes);
        return hash('sha256', json_encode($hashes, JSON_THROW_ON_ERROR));
    }

    /**
     * Sign a package directory and return a detached signature envelope.
     *
     * @return array{key_id: string, algorithm: string, digest: string, signature: string, signed_at: string}
     */
    public function signDirectory(string $directory, string $keyId, string $secretKeyBase64, string $algorithm = 'ed25519'): array
    {
        $digest = $this->hashDirectory($directory);
        $rawKey = base64_decode($secretKeyBase64, true);
        if ($rawKey === false) {
            throw new RuntimeException('Invalid base64 secret key.');
        }

        if ($algorithm === 'ed25519' && function_exists('sodium_crypto_sign_detached')) {
            $sig = base64_encode(\sodium_crypto_sign_detached($digest, $rawKey));
        } elseif ($algorithm === 'hmac-sha256') {
            $sig = base64_encode(hash_hmac('sha256', $digest, $rawKey, true));
        } else {
            throw new RuntimeException(sprintf('Unsupported or unavailable signing algorithm: %s', $algorithm));
        }

        return [
            'key_id'    => $keyId,
            'algorithm' => $algorithm,
            'digest'    => $digest,
            'signature' => $sig,
            'signed_at' => gmdate('c'),
        ];
    }

    /**
     * Verify a package directory against a signature envelope using the trust store.
     *
     * @param array{key_id: string, algorithm: string, digest: string, signature: string} $envelope
     */
    public function verifyDirectory(string $directory, array $envelope): bool
    {
        $keyId = $envelope['key_id'] ?? '';
        if (!isset($this->trustStore[$keyId])) {
            return false;
        }

        $trusted = $this->trustStore[$keyId];
        if ($trusted['algorithm'] !== ($envelope['algorithm'] ?? '')) {
            return false;
        }

        $actualDigest = $this->hashDirectory($directory);
        if (!hash_equals($actualDigest, (string) ($envelope['digest'] ?? ''))) {
            return false;
        }

        $rawKey = base64_decode($trusted['key'], true);
        $rawSig = base64_decode((string) ($envelope['signature'] ?? ''), true);
        if ($rawKey === false || $rawSig === false) {
            return false;
        }

        if ($trusted['algorithm'] === 'ed25519' && function_exists('sodium_crypto_sign_verify_detached')) {
            return \sodium_crypto_sign_verify_detached($rawSig, $actualDigest, $rawKey);
        }

        if ($trusted['algorithm'] === 'hmac-sha256') {
            $expected = hash_hmac('sha256', $actualDigest, $rawKey, true);
            return hash_equals($expected, $rawSig);
        }

        return false;
    }
}
