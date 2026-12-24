<?php

declare(strict_types=1);

namespace RainbowDrive\Update;

use RuntimeException;

final class ManifestSigner
{
    public const ALGORITHM = 'ed25519';

    public static function generateKeyPair(): array
    {
        if (!extension_loaded('sodium')) {
            throw new RuntimeException('sodium_extension_missing');
        }

        $keypair = sodium_crypto_sign_keypair();
        $publicKey = sodium_crypto_sign_publickey($keypair);
        $secretKey = sodium_crypto_sign_secretkey($keypair);

        return [
            'public_key' => base64_encode($publicKey),
            'private_key' => base64_encode($secretKey),
        ];
    }

    public static function canonicalPayload(array $manifest): string
    {
        $payload = $manifest;
        unset($payload['signature']);
        $normalized = self::normalizeValue($payload);

        return json_encode(
            $normalized,
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR
        );
    }

    public static function sign(array $manifest, string $privateKeyBase64): array
    {
        if (!extension_loaded('sodium')) {
            throw new RuntimeException('sodium_extension_missing');
        }

        $secretKey = base64_decode(trim($privateKeyBase64), true);
        if (!is_string($secretKey) || strlen($secretKey) !== SODIUM_CRYPTO_SIGN_SECRETKEYBYTES) {
            throw new RuntimeException('invalid_private_key');
        }

        $canonical = self::canonicalPayload($manifest);
        $signature = sodium_crypto_sign_detached($canonical, $secretKey);

        $signed = $manifest;
        $signed['signature'] = [
            'algorithm' => self::ALGORITHM,
            'value' => base64_encode($signature),
        ];

        return $signed;
    }

    public static function verify(array $manifest, string $publicKeyBase64, ?string &$error = null): bool
    {
        if (!extension_loaded('sodium')) {
            $error = 'sodium_extension_missing';
            return false;
        }

        $trimmedKey = trim($publicKeyBase64);
        if ($trimmedKey === '') {
            $error = 'manifest_public_key_not_configured';
            return false;
        }

        $publicKey = base64_decode($trimmedKey, true);
        if (!is_string($publicKey) || strlen($publicKey) !== SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES) {
            $error = 'invalid_manifest_public_key';
            return false;
        }

        $sigBlock = $manifest['signature'] ?? null;
        if (!is_array($sigBlock)) {
            $error = 'missing_manifest_signature';
            return false;
        }

        if (($sigBlock['algorithm'] ?? '') !== self::ALGORITHM) {
            $error = 'unsupported_signature_algorithm';
            return false;
        }

        $sigValue = $sigBlock['value'] ?? '';
        if (!is_string($sigValue) || trim($sigValue) === '') {
            $error = 'missing_manifest_signature';
            return false;
        }

        $sigBinary = base64_decode(trim($sigValue), true);
        if (!is_string($sigBinary) || strlen($sigBinary) !== SODIUM_CRYPTO_SIGN_BYTES) {
            $error = 'invalid_signature_encoding';
            return false;
        }

        try {
            $canonical = self::canonicalPayload($manifest);
        } catch (\Throwable $e) {
            $error = 'manifest_canonicalize_failed';
            return false;
        }

        if (!sodium_crypto_sign_verify_detached($sigBinary, $canonical, $publicKey)) {
            $error = 'invalid_manifest_signature';
            return false;
        }

        $error = null;
        return true;
    }

    private static function normalizeValue(mixed $value): mixed
    {
        if (!is_array($value)) {
            return $value;
        }

        if (array_is_list($value)) {
            $list = [];
            foreach ($value as $item) {
                $list[] = self::normalizeValue($item);
            }
            return $list;
        }

        ksort($value, SORT_STRING);
        $map = [];
        foreach ($value as $key => $item) {
            $map[$key] = self::normalizeValue($item);
        }

        return $map;
    }
}
