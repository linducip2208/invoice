<?php

namespace App\Services;

use App\Models\AppSetting;
use RuntimeException;

/**
 * VAPID key management for Web Push.
 *
 * Source of truth, in order:
 *   1. env VAPID_PUBLIC_KEY + VAPID_PRIVATE_KEY (only when BOTH are set)
 *   2. app_settings, generated once by `php artisan pwa:vapid` or lazily on
 *      the first subscribe request; the private key is encrypted at rest.
 */
class PwaVapid
{
    public const PUBLIC_SETTING = 'pwa.vapid_public_key';
    public const PRIVATE_SETTING = 'pwa.vapid_private_key';

    public function subject(): string
    {
        return (string) config('pwa.vapid.subject');
    }

    public function publicKey(): ?string
    {
        return $this->envPair()['public'] ?? $this->stored(self::PUBLIC_SETTING);
    }

    public function privateKey(): ?string
    {
        $env = $this->envPair();
        if ($env) {
            return $env['private'];
        }

        $stored = $this->stored(self::PRIVATE_SETTING);
        if (! $stored) {
            return null;
        }

        try {
            return decrypt($stored);
        } catch (\Throwable) {
            return null;
        }
    }

    public function configured(): bool
    {
        return $this->publicKey() !== null && $this->privateKey() !== null;
    }

    /**
     * Generate + persist a key pair only when none is configured yet.
     */
    public function ensureKeys(): bool
    {
        if ($this->configured() || $this->envPair() !== null) {
            return false;
        }

        $this->generate();

        return true;
    }

    /**
     * Replace the stored pair. Existing subscriptions signed with the old
     * key stop working, so this requires an explicit call.
     *
     * @return array{publicKey: string, privateKey: string}
     */
    public function generate(): array
    {
        [$publicKey, $privateKey] = $this->createRawKeys();

        $this->put(self::PUBLIC_SETTING, $publicKey);
        $this->put(self::PRIVATE_SETTING, encrypt($privateKey));

        return ['publicKey' => $publicKey, 'privateKey' => $privateKey];
    }

    public function usingEnv(): bool
    {
        return $this->envPair() !== null;
    }

    /**
     * P-256 pair as base64url: 65-byte uncompressed point + 32-byte scalar.
     *
     * Done with ext-openssl directly (instead of JWKFactory) so we can pass an
     * explicit openssl.cnf: some Windows PHP builds ship without a default
     * config, which makes EC key creation fail with "Unable to create the key".
     *
     * @return array{0: string, 1: string}
     */
    private function createRawKeys(): array
    {
        $args = [
            'private_key_type' => OPENSSL_KEYTYPE_EC,
            'curve_name' => 'prime256v1',
        ];

        $key = @openssl_pkey_new($args);

        if (! $key) {
            foreach ($this->opensslConfigCandidates() as $config) {
                $key = @openssl_pkey_new($args + ['config' => $config]);

                if ($key) {
                    break;
                }
            }
        }

        if (! $key) {
            throw new RuntimeException(
                'Web Push key generation failed: OpenSSL cannot create a P-256 key. ' .
                'Set OPENSSL_CONF to a valid openssl.cnf (or run `php artisan pwa:vapid` on a server with one).'
            );
        }

        $ec = openssl_pkey_get_details($key)['ec'] ?? [];

        if (! isset($ec['x'], $ec['y'], $ec['d'])) {
            throw new RuntimeException('Web Push key generation failed: incomplete EC key details.');
        }

        $public = "\x04" . $this->padCoordinate($ec['x']) . $this->padCoordinate($ec['y']);

        return [$this->base64Url($public), $this->base64Url($this->padCoordinate($ec['d']))];
    }

    private function padCoordinate(string $value): string
    {
        return str_pad($value, 32, "\0", STR_PAD_LEFT);
    }

    private function base64Url(string $binary): string
    {
        return rtrim(strtr(base64_encode($binary), '+/', '-_'), '=');
    }

    /** @return list<string> */
    private function opensslConfigCandidates(): array
    {
        $candidates = array_filter([
            getenv('OPENSSL_CONF') ?: null,
            dirname(PHP_BINARY) . DIRECTORY_SEPARATOR . 'extras' . DIRECTORY_SEPARATOR . 'ssl' . DIRECTORY_SEPARATOR . 'openssl.cnf',
            'C:' . DIRECTORY_SEPARATOR . 'Program Files' . DIRECTORY_SEPARATOR . 'Git' . DIRECTORY_SEPARATOR . 'usr' . DIRECTORY_SEPARATOR . 'ssl' . DIRECTORY_SEPARATOR . 'openssl.cnf',
            '/etc/ssl/openssl.cnf',
            '/usr/local/ssl/openssl.cnf',
        ]);

        foreach (glob(dirname(PHP_BINARY) . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . '*ssl*' . DIRECTORY_SEPARATOR . 'openssl.cnf') ?: [] as $found) {
            $candidates[] = $found;
        }

        return array_values(array_filter($candidates, 'is_file'));
    }

    /** @return array{public: string, private: string}|null */
    private function envPair(): ?array
    {
        $public = config('pwa.vapid.public_key');
        $private = config('pwa.vapid.private_key');

        return ($public && $private) ? ['public' => $public, 'private' => $private] : null;
    }

    private function stored(string $key): ?string
    {
        $value = AppSetting::all_cached()[$key] ?? null;

        return is_string($value) && $value !== '' ? $value : null;
    }

    private function put(string $key, string $value): void
    {
        AppSetting::updateOrCreate(['key' => $key], ['value' => $value, 'group' => 'pwa']);
    }
}
