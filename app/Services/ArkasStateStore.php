<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;

class ArkasStateStore
{
    public const MODE_LOCAL = 'local';

    public const MODE_ONLINE = 'online';

    public function getStatePath(): string
    {
        return str_replace('\\', '/', trim((string) config('arkas.state_path', storage_path('app/arkas_uploads/state.json'))));
    }

    /**
     * Read full state JSON or empty array if not yet initialized.
     *
     * @return array<string, mixed>
     */
    public function read(): array
    {
        $path = $this->getStatePath();
        if ($path === '' || ! is_file($path)) {
            return [];
        }

        $raw = @file_get_contents($path);
        if (! is_string($raw) || trim($raw) === '') {
            return [];
        }

        $decoded = json_decode($raw, true);

        return is_array($decoded) ? $decoded : [];
    }

    /**
     * Resolve effective active mode ('local' or 'online') with backward-compatible default
     * when state.json has not yet been explicitly saved.
     *
     * @return 'local'|'online'
     */
    public function getActiveMode(): string
    {
        $state = $this->read();
        $explicit = $state['active_mode'] ?? null;

        if ($explicit === self::MODE_LOCAL || $explicit === self::MODE_ONLINE) {
            return $explicit;
        }

        $manualPath = trim((string) config('arkas.db_path', ''), "\"' \t\n\r\0\x0B");
        $uploadPath = str_replace('\\', '/', trim((string) config('arkas.upload_path', storage_path('app/arkas_uploads/arkas.db'))));

        if ($manualPath === '' && $uploadPath !== '' && is_file($uploadPath)) {
            return self::MODE_ONLINE;
        }

        return self::MODE_LOCAL;
    }

    /**
     * Explicitly set active mode ('local' or 'online').
     */
    public function setActiveMode(string $mode): string
    {
        $normalized = $mode === self::MODE_ONLINE ? self::MODE_ONLINE : self::MODE_LOCAL;
        $state = $this->read();
        $state['active_mode'] = $normalized;
        $this->writeAtomically($state);

        return $normalized;
    }

    /**
     * Store hashed 4-6 digit synchronization PIN for the Agent Tool.
     */
    public function setAgentPin(string $pin): void
    {
        $state = $this->read();
        $agent = is_array($state['agent'] ?? null) ? $state['agent'] : [];

        $agent['pin_hash'] = Hash::make($pin);
        $agent['pin_updated_at'] = Carbon::now()->toIso8601String();
        $state['agent'] = $agent;

        $this->writeAtomically($state);
    }

    /**
     * Generate a fresh 64-character hex token for a given agent slot, store its SHA-256 hash,
     * and return plaintext once.
     */
    private function rotateTokenSlot(string $hashKey, string $tsKey): string
    {
        $plainToken = bin2hex(random_bytes(32));
        $state = $this->read();
        $agent = is_array($state['agent'] ?? null) ? $state['agent'] : [];

        $agent[$hashKey] = hash('sha256', $plainToken);
        $agent[$tsKey] = Carbon::now()->toIso8601String();
        $state['agent'] = $agent;

        $this->writeAtomically($state);

        return $plainToken;
    }

    /**
     * Immediately clear a token slot without affecting other token slots.
     */
    private function revokeTokenSlot(string $hashKey, string $tsKey): void
    {
        $state = $this->read();
        $agent = is_array($state['agent'] ?? null) ? $state['agent'] : [];

        $agent[$hashKey] = null;
        $agent[$tsKey] = null;
        $state['agent'] = $agent;

        $this->writeAtomically($state);
    }

    private function hasTokenSlot(string $hashKey): bool
    {
        $state = $this->read();
        $hash = $state['agent'][$hashKey] ?? null;

        return is_string($hash) && strlen($hash) === 64;
    }

    /**
     * Generate a fresh 64-character hex token, store its SHA-256 hash, and return plaintext once.
     */
    public function rotateAgentToken(): string
    {
        return $this->rotateTokenSlot('token_hash', 'token_created_at');
    }

    /**
     * Immediately revoke the active Agent Sync token.
     */
    public function revokeAgentToken(): void
    {
        $this->revokeTokenSlot('token_hash', 'token_created_at');
    }

    /**
     * Generate a fresh 64-character hex token specifically for the ARKAS Auto-Fill Helper,
     * storing both its SHA-256 hash (for constant-time verification) and an encrypted copy
     * (so authorized users can reveal/copy it later), keeping the Agent Sync (.bat) token independent.
     */
    public function rotateHelperToken(): string
    {
        $plainToken = bin2hex(random_bytes(32));
        $state = $this->read();
        $agent = is_array($state['agent'] ?? null) ? $state['agent'] : [];

        $agent['helper_token_hash'] = hash('sha256', $plainToken);
        $agent['helper_token_encrypted'] = Crypt::encryptString($plainToken);
        $agent['helper_token_preview'] = $this->maskTokenPreview($plainToken);
        $agent['helper_token_created_at'] = Carbon::now()->toIso8601String();
        $state['agent'] = $agent;

        $this->writeAtomically($state);

        return $plainToken;
    }

    /**
     * Immediately revoke the active Auto-Fill Helper token without affecting the Agent Sync (.bat) token,
     * and clear any pending 6-digit pairing code and encrypted token copy.
     */
    public function revokeHelperToken(): void
    {
        $state = $this->read();
        $agent = is_array($state['agent'] ?? null) ? $state['agent'] : [];

        $agent['helper_token_hash'] = null;
        $agent['helper_token_encrypted'] = null;
        $agent['helper_token_preview'] = null;
        $agent['helper_token_created_at'] = null;
        $agent['pairing_code_hash'] = null;
        $agent['pairing_expires_at'] = null;
        $state['agent'] = $agent;

        $this->writeAtomically($state);
    }

    /**
     * Decrypt the stored Helper token if available and verified against its SHA-256 hash.
     */
    public function getDecryptedHelperToken(): ?string
    {
        $state = $this->read();
        $storedHash = $state['agent']['helper_token_hash'] ?? null;
        $encrypted = $state['agent']['helper_token_encrypted'] ?? null;

        if (
            ! is_string($storedHash)
            || strlen($storedHash) !== 64
            || ! is_string($encrypted)
            || $encrypted === ''
        ) {
            return null;
        }

        try {
            $decrypted = Crypt::decryptString($encrypted);
        } catch (\Throwable) {
            return null;
        }

        if ($decrypted === '' || ! hash_equals($storedHash, hash('sha256', $decrypted))) {
            return null;
        }

        return $decrypted;
    }

    private function maskTokenPreview(string $plainToken): string
    {
        return substr($plainToken, 0, 8).'••••••••'.substr($plainToken, -6);
    }

    /**
     * Generate a short-lived, single-use 6-digit pairing code (stored as SHA-256 hash).
     *
     * @return array{code: string, formatted_code: string, expires_at: string, ttl_seconds: int}
     */
    public function issueHelperPairingCode(int $ttlSeconds = 300): array
    {
        $ttl = max(60, min(900, $ttlSeconds));
        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $expiresAt = Carbon::now()->addSeconds($ttl)->toIso8601String();

        $state = $this->read();
        $agent = is_array($state['agent'] ?? null) ? $state['agent'] : [];
        $agent['pairing_code_hash'] = hash('sha256', $code);
        $agent['pairing_expires_at'] = $expiresAt;
        $state['agent'] = $agent;

        $this->writeAtomically($state);

        return [
            'code' => $code,
            'formatted_code' => substr($code, 0, 3).'-'.substr($code, 3, 3),
            'expires_at' => $expiresAt,
            'ttl_seconds' => $ttl,
        ];
    }

    /**
     * Exchange a valid single-use 6-digit pairing code + Sync PIN for a fresh Helper token.
     * Burns the pairing code immediately on success without affecting the Agent Sync (.bat) token.
     */
    public function exchangeHelperPairingCode(string $plainCode, string $plainPin): ?string
    {
        $digits = preg_replace('/\D+/', '', $plainCode) ?? '';
        if (strlen($digits) !== 6 || $plainPin === '') {
            return null;
        }

        $state = $this->read();
        $agent = is_array($state['agent'] ?? null) ? $state['agent'] : [];
        $storedCodeHash = $agent['pairing_code_hash'] ?? null;
        $expiresAtRaw = $agent['pairing_expires_at'] ?? null;
        $storedPinHash = $agent['pin_hash'] ?? null;

        if (
            ! is_string($storedCodeHash)
            || strlen($storedCodeHash) !== 64
            || ! is_string($expiresAtRaw)
            || $expiresAtRaw === ''
            || ! is_string($storedPinHash)
            || $storedPinHash === ''
        ) {
            return null;
        }

        try {
            if (Carbon::parse($expiresAtRaw)->isPast()) {
                return null;
            }
        } catch (\Throwable) {
            return null;
        }

        if (! hash_equals($storedCodeHash, hash('sha256', $digits))) {
            return null;
        }

        if (! Hash::check($plainPin, $storedPinHash)) {
            return null;
        }

        $plainToken = bin2hex(random_bytes(32));
        $agent['pairing_code_hash'] = null;
        $agent['pairing_expires_at'] = null;
        $agent['helper_token_hash'] = hash('sha256', $plainToken);
        $agent['helper_token_encrypted'] = Crypt::encryptString($plainToken);
        $agent['helper_token_preview'] = $this->maskTokenPreview($plainToken);
        $agent['helper_token_created_at'] = Carbon::now()->toIso8601String();
        $state['agent'] = $agent;

        $this->writeAtomically($state);

        return $plainToken;
    }

    public function hasAgentToken(): bool
    {
        return $this->hasTokenSlot('token_hash');
    }

    public function hasHelperToken(): bool
    {
        return $this->hasTokenSlot('helper_token_hash');
    }

    public function hasAnyAgentToken(): bool
    {
        return $this->hasAgentToken() || $this->hasHelperToken();
    }

    public function hasAgentPin(): bool
    {
        $state = $this->read();
        $hash = $state['agent']['pin_hash'] ?? null;

        return is_string($hash) && $hash !== '';
    }

    /**
     * Verify either Agent Sync token or Auto-Fill Helper token together with the PIN in constant time.
     */
    public function verifyAgentCredentials(string $plainToken, string $plainPin): bool
    {
        if ($plainToken === '' || $plainPin === '') {
            return false;
        }

        $state = $this->read();
        $storedTokenHash = $state['agent']['token_hash'] ?? null;
        $storedHelperTokenHash = $state['agent']['helper_token_hash'] ?? null;
        $storedPinHash = $state['agent']['pin_hash'] ?? null;

        if (! is_string($storedPinHash) || $storedPinHash === '') {
            return false;
        }

        $incomingHash = hash('sha256', $plainToken);
        $matchesAgent = is_string($storedTokenHash) && strlen($storedTokenHash) === 64 && hash_equals($storedTokenHash, $incomingHash);
        $matchesHelper = is_string($storedHelperTokenHash) && strlen($storedHelperTokenHash) === 64 && hash_equals($storedHelperTokenHash, $incomingHash);

        if (! $matchesAgent && ! $matchesHelper) {
            return false;
        }

        return Hash::check($plainPin, $storedPinHash);
    }

    /**
     * Safe metadata summary for UI (never exposes hashes or secrets).
     *
     * @return array{has_token: bool, has_helper_token: bool, can_copy_helper_token: bool, helper_token_preview: string|null, has_pin: bool, token_created_at: string|null, helper_token_created_at: string|null, pin_updated_at: string|null}
     */
    public function getAgentSummary(): array
    {
        $state = $this->read();
        $agent = is_array($state['agent'] ?? null) ? $state['agent'] : [];

        $encrypted = $agent['helper_token_encrypted'] ?? null;
        $preview = $agent['helper_token_preview'] ?? null;

        return [
            'has_token' => $this->hasAgentToken(),
            'has_helper_token' => $this->hasHelperToken(),
            'can_copy_helper_token' => is_string($encrypted) && $encrypted !== '',
            'helper_token_preview' => is_string($preview) && $preview !== '' ? $preview : null,
            'has_pin' => $this->hasAgentPin(),
            'token_created_at' => $this->formatIsoDate($agent['token_created_at'] ?? null),
            'helper_token_created_at' => $this->formatIsoDate($agent['helper_token_created_at'] ?? null),
            'pin_updated_at' => $this->formatIsoDate($agent['pin_updated_at'] ?? null),
        ];
    }

    /**
     * Record metadata of the latest verified arkas.db upload.
     *
     * @param  array<string, mixed>  $meta
     */
    public function recordUpload(array $meta): void
    {
        $state = $this->read();
        $state['last_upload'] = [
            'uploaded_at' => (string) ($meta['uploaded_at'] ?? Carbon::now()->toIso8601String()),
            'size_bytes' => (int) ($meta['size_bytes'] ?? 0),
            'sha256' => isset($meta['sha256']) && is_string($meta['sha256']) ? strtolower($meta['sha256']) : null,
            'via' => ($meta['via'] ?? 'browser') === 'agent' ? 'agent' : 'browser',
            'device_name' => isset($meta['device_name']) && is_string($meta['device_name']) && trim($meta['device_name']) !== ''
                ? mb_substr(trim($meta['device_name']), 0, 120)
                : null,
            'uploaded_by' => isset($meta['uploaded_by']) && is_string($meta['uploaded_by']) && trim($meta['uploaded_by']) !== ''
                ? mb_substr(trim($meta['uploaded_by']), 0, 120)
                : null,
            'years' => array_values(array_map('strval', is_array($meta['years'] ?? null) ? $meta['years'] : [])),
        ];

        $this->writeAtomically($state);
    }

    /**
     * Clear metadata of the uploaded file when removed from server.
     */
    public function clearLastUpload(): void
    {
        $state = $this->read();
        unset($state['last_upload']);
        $this->writeAtomically($state);
    }

    /**
     * @return array{uploaded_at: string|null, uploaded_at_iso: string|null, size_bytes: int|null, sha256: string|null, via: string|null, device_name: string|null, uploaded_by: string|null, years: array<int, string>}|null
     */
    public function getLastUpload(): ?array
    {
        $state = $this->read();
        $last = $state['last_upload'] ?? null;
        if (! is_array($last)) {
            return null;
        }

        $iso = is_string($last['uploaded_at'] ?? null) ? $last['uploaded_at'] : null;

        return [
            'uploaded_at' => $this->formatIsoDate($iso),
            'uploaded_at_iso' => $iso,
            'size_bytes' => isset($last['size_bytes']) ? (int) $last['size_bytes'] : null,
            'sha256' => is_string($last['sha256'] ?? null) ? $last['sha256'] : null,
            'via' => is_string($last['via'] ?? null) ? $last['via'] : null,
            'device_name' => is_string($last['device_name'] ?? null) ? $last['device_name'] : null,
            'uploaded_by' => is_string($last['uploaded_by'] ?? null) ? $last['uploaded_by'] : null,
            'years' => array_values(array_map('strval', is_array($last['years'] ?? null) ? $last['years'] : [])),
        ];
    }

    /**
     * @param  array<string, mixed>  $state
     */
    protected function writeAtomically(array $state): void
    {
        $path = $this->getStatePath();
        $dir = dirname($path);
        if (! is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }

        $encoded = json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        if (! is_string($encoded)) {
            throw new \RuntimeException('Gagal menyerialisasi state konfigurasi ARKAS.');
        }

        $tmpPath = $path.'.'.bin2hex(random_bytes(6)).'.tmp';
        if (file_put_contents($tmpPath, $encoded, LOCK_EX) === false) {
            throw new \RuntimeException('Gagal menulis file sementara konfigurasi ARKAS.');
        }

        if (! @rename($tmpPath, $path)) {
            if (! @copy($tmpPath, $path)) {
                @unlink($tmpPath);
                throw new \RuntimeException('Gagal menyimpan file konfigurasi ARKAS.');
            }
            @unlink($tmpPath);
        }
    }

    protected function formatIsoDate(mixed $iso): ?string
    {
        if (! is_string($iso) || trim($iso) === '') {
            return null;
        }

        try {
            return Carbon::parse($iso)->format('d M Y, H:i');
        } catch (\Throwable) {
            return $iso;
        }
    }
}
