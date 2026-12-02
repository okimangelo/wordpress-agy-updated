<?php

declare(strict_types=1);

namespace WordPress\Agy\AgentWeb;

use RuntimeException;

/**
 * Modern Core Authentication: Passkeys/WebAuthn Challenges, RFC 6238 TOTP 2FA & OAuth 2.1 PKCE (Upgrade 8).
 */
final class ModernAuthManager
{
    private const BASE32_ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    /** @var array<string, array{user_id: int, rp_id: string, origin: string, expires_at: int}> */
    private array $webAuthnChallenges = [];

    /** @var array<int, list<array{credential_id: string, public_key: string, sign_count: int}>> */
    private array $passkeys = [];

    /**
     * Issue a WebAuthn registration/authentication challenge for a user.
     *
     * @return array{challenge: string, rp_id: string, origin: string, expires_at: int}
     */
    public function issueWebAuthnChallenge(int $userId, string $rpId, string $origin, int $ttlSeconds = 300): array
    {
        $challenge = self::base64UrlEncode(random_bytes(32));
        $expiresAt = time() + max(30, $ttlSeconds);

        $this->webAuthnChallenges[$challenge] = [
            'user_id'    => $userId,
            'rp_id'      => $rpId,
            'origin'     => rtrim($origin, '/'),
            'expires_at' => $expiresAt,
        ];

        return [
            'challenge'  => $challenge,
            'rp_id'      => $rpId,
            'origin'     => rtrim($origin, '/'),
            'expires_at' => $expiresAt,
        ];
    }

    /**
     * Verify a WebAuthn clientDataJSON payload against an active one-time challenge and register the credential.
     */
    public function completePasskeyRegistration(
        string $challenge,
        string $clientDataJson,
        string $credentialId,
        string $publicKeyPem,
    ): bool {
        $record = $this->webAuthnChallenges[$challenge] ?? null;
        if ($record === null || $record['expires_at'] < time()) {
            unset($this->webAuthnChallenges[$challenge]);
            return false;
        }

        $clientData = json_decode($clientDataJson, true);
        if (!is_array($clientData)) {
            return false;
        }

        $valid = ($clientData['type'] ?? '') === 'webauthn.create'
            && hash_equals($challenge, (string) ($clientData['challenge'] ?? ''))
            && hash_equals($record['origin'], rtrim((string) ($clientData['origin'] ?? ''), '/'));

        // Consume one-time challenge regardless of outcome to prevent replay.
        unset($this->webAuthnChallenges[$challenge]);

        if (!$valid) {
            return false;
        }

        $this->passkeys[$record['user_id']][] = [
            'credential_id' => $credentialId,
            'public_key'    => $publicKeyPem,
            'sign_count'    => 0,
        ];

        return true;
    }

    /**
     * @return list<array{credential_id: string, public_key: string, sign_count: int}>
     */
    public function getUserPasskeys(int $userId): array
    {
        return $this->passkeys[$userId] ?? [];
    }

    /**
     * Generate a Base32-encoded TOTP secret (RFC 6238).
     */
    public function generateTotpSecret(int $bytes = 20): string
    {
        $raw    = random_bytes($bytes);
        $binary = '';
        for ($i = 0, $len = strlen($raw); $i < $len; $i++) {
            $binary .= str_pad(decbin(ord($raw[$i])), 8, '0', STR_PAD_LEFT);
        }

        $secret = '';
        foreach (str_split($binary, 5) as $chunk) {
            $chunk   = str_pad($chunk, 5, '0', STR_PAD_RIGHT);
            $secret .= self::BASE32_ALPHABET[bindec($chunk)];
        }

        return $secret;
    }

    /**
     * Compute a 6-digit RFC 6238 TOTP code for a given Base32 secret and timestamp.
     */
    public function computeTotpCode(string $base32Secret, ?int $timestamp = null, int $period = 30, int $digits = 6): string
    {
        $key     = self::base32Decode($base32Secret);
        $counter = intdiv($timestamp ?? time(), $period);
        $binTime = pack('N*', 0, $counter);
        $hash    = hash_hmac('sha1', $binTime, $key, true);
        $offset  = ord($hash[strlen($hash) - 1]) & 0x0F;
        $code    = (
            ((ord($hash[$offset]) & 0x7F) << 24) |
            ((ord($hash[$offset + 1]) & 0xFF) << 16) |
            ((ord($hash[$offset + 2]) & 0xFF) << 8) |
            (ord($hash[$offset + 3]) & 0xFF)
        ) % (10 ** $digits);

        return str_pad((string) $code, $digits, '0', STR_PAD_LEFT);
    }

    /**
     * Verify a TOTP code allowing +/- $window periods of clock skew.
     */
    public function verifyTotpCode(string $base32Secret, string $code, ?int $timestamp = null, int $window = 1, int $period = 30): bool
    {
        $ts = $timestamp ?? time();
        for ($i = -$window; $i <= $window; $i++) {
            $expected = $this->computeTotpCode($base32Secret, $ts + ($i * $period), $period);
            if (hash_equals($expected, trim($code))) {
                return true;
            }
        }
        return false;
    }

    /**
     * Verify an OAuth 2.1 PKCE S256 code_verifier against a stored code_challenge.
     */
    public function verifyPkceS256(string $codeVerifier, string $codeChallenge): bool
    {
        if (strlen($codeVerifier) < 43 || strlen($codeVerifier) > 128) {
            return false;
        }
        $computed = self::base64UrlEncode(hash('sha256', $codeVerifier, true));
        return hash_equals($computed, $codeChallenge);
    }

    public static function base64UrlEncode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    private static function base32Decode(string $secret): string
    {
        $secret = strtoupper(preg_replace('/[^A-Z2-7]/', '', $secret) ?? '');
        $binary = '';

        for ($i = 0, $len = strlen($secret); $i < $len; $i++) {
            $pos = strpos(self::BASE32_ALPHABET, $secret[$i]);
            if ($pos === false) {
                throw new RuntimeException('Invalid Base32 character in TOTP secret.');
            }
            $binary .= str_pad(decbin($pos), 5, '0', STR_PAD_LEFT);
        }

        $bytes = '';
        foreach (str_split($binary, 8) as $byte) {
            if (strlen($byte) === 8) {
                $bytes .= chr(bindec($byte));
            }
        }

        return $bytes;
    }
}
