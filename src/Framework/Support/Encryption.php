<?php

namespace Give\Framework\Support;

use Throwable;

/**
 * Encrypts values stored in the database, such as credentials, with XChaCha20-Poly1305.
 *
 * The key is derived from the first of these that is set:
 *
 * 1. The GIVE_ENCRYPTION_KEY constant.
 * 2. The site's logged-in key and salt, from wp_salt().
 *
 * Decryption tries every available key, so values encrypted before GIVE_ENCRYPTION_KEY was defined
 * stay readable. Each value is bound to a context, such as the name of its setting, so a value
 * copied to another setting does not decrypt.
 *
 * Defining GIVE_DISABLE_ENCRYPTION as true turns encryption off. Code that stores encrypted values
 * checks isEnabled() and stores them decrypted instead.
 *
 * Values already stored follow adding GIVE_ENCRYPTION_KEY, and setting or removing
 * GIVE_DISABLE_ENCRYPTION, on the next admin page load by a user who manages GiveWP settings, or
 * within a day through the daily scheduled event. Changing or removing GIVE_ENCRYPTION_KEY, or
 * changing the salts (for example when a staging database is copied to production, or a security
 * plugin regenerates them), makes values encrypted with the old key unreadable.
 *
 * @since 4.21.0.1
 */
final class Encryption
{
    /**
     * Prefix of every encrypted value. The number is the format version.
     *
     * @since 4.21.0.1
     */
    public const PREFIX = 'give_encrypted_v1:';

    /**
     * Key of the hash that derives an encryption key from its source, so this key differs from any
     * other key derived from the same source.
     *
     * @since 4.21.0.1
     */
    private const KEY_DERIVATION_KEY = 'givewp-encryption-key-v1';

    /**
     * SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES
     *
     * @since 4.21.0.1
     */
    private const NONCE_BYTES = 24;

    /**
     * SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_KEYBYTES
     *
     * @since 4.21.0.1
     */
    private const KEY_BYTES = 32;

    /**
     * Name of the constant that holds the primary key source.
     *
     * @since 4.21.0.1
     *
     * @var string
     */
    private static $keyConstant = 'GIVE_ENCRYPTION_KEY';

    /**
     * Name of the constant that turns encryption off.
     *
     * @since 4.21.0.1
     *
     * @var string
     */
    private static $disableConstant = 'GIVE_DISABLE_ENCRYPTION';

    /**
     * Derived keys by key source, so each source is hashed once per request.
     *
     * @since 4.21.0.1
     *
     * @var array<string, string>
     */
    private static $derivedKeys = [];

    /**
     * Results of decryption for this request: the plaintext and the index of the key that decrypted
     * it, or null when no key did.
     *
     * @since 4.21.0.1
     *
     * @var array<string, array{0: string, 1: int}|null>
     */
    private static $decrypted = [];

    /**
     * Whether values should be stored encrypted: the functions exist and encryption is not turned off.
     *
     * @since 4.21.0.1
     */
    public static function isEnabled(): bool
    {
        if (defined(self::$disableConstant) && constant(self::$disableConstant)) {
            return false;
        }

        return self::isAvailable();
    }

    /**
     * Name of the source of the primary key, "constant" or "salt". Tells whether stored values need
     * encrypting again without deriving a key.
     *
     * @since 4.21.0.1
     */
    public static function primaryKeySource(): string
    {
        return null === self::constantSource() ? 'salt' : 'constant';
    }

    /**
     * Whether the value has the format encrypt() returns. It does not check that it can be decrypted.
     *
     * @since 4.21.0.1
     *
     * @param mixed $value
     */
    public static function isEncrypted($value): bool
    {
        return is_string($value) && 0 === strpos($value, self::PREFIX);
    }

    /**
     * Returns the value encrypted with the primary key, or null when it cannot be encrypted or the
     * result does not decrypt back to the value.
     *
     * @since 4.21.0.1
     */
    public static function encrypt(string $value, string $context): ?string
    {
        $keys = self::keys();

        if (!$keys) {
            return null;
        }

        try {
            $nonce = random_bytes(self::NONCE_BYTES);
            $ciphertext = sodium_crypto_aead_xchacha20poly1305_ietf_encrypt($value, $context, $nonce, $keys[0]);

            /* A value is returned only once it decrypts back, so nothing unreadable is ever stored. */
            if (sodium_crypto_aead_xchacha20poly1305_ietf_decrypt($ciphertext, $context, $nonce, $keys[0]) !== $value) {
                return null;
            }
        } catch (Throwable $exception) {
            return null;
        }

        // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Stores the binary ciphertext as text.
        $encrypted = self::PREFIX . base64_encode($nonce . $ciphertext);

        self::$decrypted[self::cacheKey($encrypted, $context, $keys)] = [$value, 0];

        return $encrypted;
    }

    /**
     * Returns the value decrypted, or null when it is not encrypted, was changed, or was encrypted
     * with a key or context that is not available.
     *
     * @since 4.21.0.1
     */
    public static function decrypt(string $value, string $context): ?string
    {
        $result = self::open($value, $context);

        return $result ? $result[0] : null;
    }

    /**
     * Returns the value encrypted again with the primary key when a key other than the primary one
     * decrypts it, else null.
     *
     * @since 4.21.0.1
     */
    public static function reencrypt(string $value, string $context): ?string
    {
        /* With one key every readable value is already encrypted with the primary key. */
        if (count(self::keys()) < 2) {
            return null;
        }

        $result = self::open($value, $context);

        if (!$result || 0 === $result[1]) {
            return null;
        }

        return self::encrypt($result[0], $context);
    }

    /**
     * @since 4.21.0.1
     *
     * @return array{0: string, 1: int}|null The plaintext and the index of the key that decrypted it.
     */
    private static function open(string $value, string $context): ?array
    {
        if (!self::isEncrypted($value)) {
            return null;
        }

        $keys = self::keys();
        $cacheKey = self::cacheKey($value, $context, $keys);

        if (array_key_exists($cacheKey, self::$decrypted)) {
            return self::$decrypted[$cacheKey];
        }

        self::$decrypted[$cacheKey] = null;

        // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Reads the ciphertext stored by encrypt().
        $decoded = base64_decode(substr($value, strlen(self::PREFIX)), true);

        if (false === $decoded || strlen($decoded) <= self::NONCE_BYTES) {
            return null;
        }

        $nonce = substr($decoded, 0, self::NONCE_BYTES);
        $ciphertext = substr($decoded, self::NONCE_BYTES);

        foreach ($keys as $index => $key) {
            try {
                $plaintext = sodium_crypto_aead_xchacha20poly1305_ietf_decrypt($ciphertext, $context, $nonce, $key);
            } catch (Throwable $exception) {
                continue;
            }

            if (is_string($plaintext)) {
                return self::$decrypted[$cacheKey] = [$plaintext, $index];
            }
        }

        return null;
    }

    /**
     * Returns the keys from every available source, primary first, without duplicates.
     *
     * @since 4.21.0.1
     *
     * @return string[]
     */
    private static function keys(): array
    {
        if (!self::isAvailable()) {
            return [];
        }

        $sources = [];

        $constantSource = self::constantSource();

        if (null !== $constantSource) {
            $sources[] = $constantSource;
        }

        if (function_exists('wp_salt')) {
            try {
                $salt = wp_salt('logged_in');
            } catch (Throwable $exception) {
                $salt = null;
            }

            if (is_string($salt) && '' !== $salt) {
                $sources[] = $salt;
            }
        }

        $keys = [];

        foreach (array_unique($sources) as $source) {
            if (!isset(self::$derivedKeys[$source])) {
                try {
                    self::$derivedKeys[$source] = sodium_crypto_generichash(
                        $source,
                        self::KEY_DERIVATION_KEY,
                        self::KEY_BYTES
                    );
                } catch (Throwable $exception) {
                    continue;
                }
            }

            $keys[] = self::$derivedKeys[$source];
        }

        return $keys;
    }

    /**
     * Returns the key source in the key constant, or null when the constant is not set or blank.
     *
     * @since 4.21.0.1
     */
    private static function constantSource(): ?string
    {
        $source = defined(self::$keyConstant) ? constant(self::$keyConstant) : null;

        return is_string($source) && '' !== trim($source) ? $source : null;
    }

    /**
     * The decryption cache key includes the keys, so a result is not reused once the keys change.
     *
     * @since 4.21.0.1
     *
     * @param string[] $keys
     */
    private static function cacheKey(string $value, string $context, array $keys): string
    {
        return $context . "\0" . implode('', $keys) . "\0" . $value;
    }

    /**
     * Whether the sodium functions exist. PHP bundles them, and WordPress ships a polyfill.
     *
     * @since 4.21.0.1
     */
    private static function isAvailable(): bool
    {
        return function_exists('random_bytes')
            && function_exists('sodium_crypto_generichash')
            && function_exists('sodium_crypto_aead_xchacha20poly1305_ietf_encrypt')
            && function_exists('sodium_crypto_aead_xchacha20poly1305_ietf_decrypt');
    }
}
