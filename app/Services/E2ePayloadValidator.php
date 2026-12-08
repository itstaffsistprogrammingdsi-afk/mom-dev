<?php

namespace App\Services;

use Illuminate\Validation\ValidationException;

class E2ePayloadValidator
{
    public const MAX_CONTENT_BYTES = 5 * 1024 * 1024;

    public const WRAPPED_KEY_BYTES = 60;

    public const SALT_BYTES = 16;

    public const NONCE_BYTES = 12;

    public const MIN_ITERATIONS = 100_000;

    public const MAX_ITERATIONS = 1_000_000;

    public function looksLikeWrapper(mixed $content): bool
    {
        return is_array($content) && array_key_exists('__mom_e2e', $content);
    }

    public function assertWrapper(mixed $content): void
    {
        if (! is_array($content) || ($content['__mom_e2e'] ?? null) !== 1) {
            $this->fail('content', 'Isi dokumen terenkripsi tidak valid.');
        }

        if (($content['v'] ?? null) !== 1) {
            $this->fail('content', 'Versi enkripsi dokumen tidak didukung.');
        }

        $nonce = $content['nonce'] ?? null;

        if (! is_string($nonce) || $this->decodedLength($nonce) !== self::NONCE_BYTES) {
            $this->fail('content', 'Nonce enkripsi dokumen tidak valid.');
        }

        $ciphertext = $content['ciphertext'] ?? null;
        $ciphertextLength = is_string($ciphertext) ? $this->decodedLength($ciphertext) : null;

        if ($ciphertextLength === null || $ciphertextLength < 16) {
            $this->fail('content', 'Ciphertext dokumen tidak valid.');
        }

        $encoded = json_encode($content);

        if ($encoded === false || strlen($encoded) > self::MAX_CONTENT_BYTES) {
            $this->fail('content', 'Ukuran dokumen terenkripsi melebihi 5 MB.');
        }
    }

    public function assertNotWrapper(mixed $content): void
    {
        if ($this->looksLikeWrapper($content)) {
            $this->fail('content', 'Dokumen ini tidak terenkripsi dan tidak menerima payload terenkripsi.');
        }
    }

    /**
     * @param  array<string, mixed>  $material
     * @return array{wrapped_key: string, kdf_salt: string, kdf_iterations: int, version: int}
     */
    public function validateKeyMaterial(array $material, string $errorPrefix = 'e2e'): array
    {
        $wrappedKey = $material['wrapped_key'] ?? null;

        if (! is_string($wrappedKey) || $this->decodedLength($wrappedKey) !== self::WRAPPED_KEY_BYTES) {
            $this->fail($this->field($errorPrefix, 'wrapped_key'), 'Kunci dokumen terbungkus tidak valid.');
        }

        $salt = $material['kdf_salt'] ?? null;

        if (! is_string($salt) || $this->decodedLength($salt) !== self::SALT_BYTES) {
            $this->fail($this->field($errorPrefix, 'kdf_salt'), 'Salt enkripsi dokumen tidak valid.');
        }

        $iterations = (int) ($material['kdf_iterations'] ?? 0);

        if ($iterations < self::MIN_ITERATIONS || $iterations > self::MAX_ITERATIONS) {
            $this->fail($this->field($errorPrefix, 'kdf_iterations'), 'Jumlah iterasi enkripsi dokumen tidak valid.');
        }

        $version = (int) ($material['version'] ?? 0);

        if ($version !== 1) {
            $this->fail($this->field($errorPrefix, 'version'), 'Versi enkripsi dokumen tidak didukung.');
        }

        return [
            'wrapped_key' => $wrappedKey,
            'kdf_salt' => $salt,
            'kdf_iterations' => $iterations,
            'version' => $version,
        ];
    }

    private function decodedLength(string $value): ?int
    {
        $decoded = base64_decode($value, true);

        return $decoded === false ? null : strlen($decoded);
    }

    private function field(string $prefix, string $field): string
    {
        return $prefix === '' ? $field : $prefix.'.'.$field;
    }

    private function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
