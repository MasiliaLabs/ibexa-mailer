<?php

declare(strict_types=1);

namespace Masilia\IbexaMailer\Security;

use SensitiveParameter;

/**
 * Encrypts the secrets of the transports (passwords, API keys) so that a dump of the database does not expose them.
 *
 * It uses the secretbox of libsodium (XSalsa20-Poly1305): authenticated, so a wrong key or an altered value is detected instead of
 * decrypting to garbage. A stored value is `enc:v1:` + base64(nonce + box): the version allows a later change of algorithm.
 *
 * The key is either configured (`masilia_ibexa_mailer.encryption_key`, base64 of 32 random bytes) or derived from the secret of the
 * application.
 *
 * @internal
 */
final readonly class SecretCipher
{
    public const string PREFIX = 'enc:v1:';

    /** Mixed into the derivation, so that this key differs from any other derived from the same secret. */
    private const string DERIVATION_CONTEXT = 'masilia/ibexa-mailer:secret:v1';

    private function __construct(
        #[SensitiveParameter]
        private string $key,
    ) {
    }

    /**
     * @param string|null $configuredKey base64 of 32 random bytes, or null / empty to derive the key from the secret
     * @param string      $appSecret     the secret of the application (kernel.secret)
     *
     * @throws SecretConfigurationException when the configured key is not base64 of 32 bytes, or there is nothing to derive one from
     */
    public static function fromConfiguration(
        #[SensitiveParameter]
        ?string $configuredKey,
        #[SensitiveParameter]
        string $appSecret,
    ): self {
        if ($configuredKey !== null && trim($configuredKey) !== '') {
            $decoded = base64_decode(trim($configuredKey), true);
            if ($decoded === false || strlen($decoded) !== SODIUM_CRYPTO_SECRETBOX_KEYBYTES) {
                throw new SecretConfigurationException('masilia_ibexa_mailer.encryption_key must be base64 of 32 bytes. Generate one with: php -r \'echo base64_encode(random_bytes(32));\'');
            }

            return new self($decoded);
        }

        if ($appSecret === '') {
            throw new SecretConfigurationException('No encryption key: set masilia_ibexa_mailer.encryption_key, or a non-empty application secret (APP_SECRET).');
        }

        return new self(hash_hkdf('sha256', $appSecret, SODIUM_CRYPTO_SECRETBOX_KEYBYTES, self::DERIVATION_CONTEXT));
    }

    public static function isEncrypted(string $value): bool
    {
        return str_starts_with($value, self::PREFIX);
    }

    public function encrypt(#[SensitiveParameter] string $plain): string
    {
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);

        return self::PREFIX.base64_encode($nonce.sodium_crypto_secretbox($plain, $nonce, $this->key));
    }

    /**
     * @throws SecretDecryptionException when the value is not encrypted, was written with another key, or was altered
     */
    public function decrypt(string $stored): string
    {
        if (!self::isEncrypted($stored)) {
            throw new SecretDecryptionException('The value is not encrypted.');
        }

        $raw = base64_decode(substr($stored, strlen(self::PREFIX)), true);
        if ($raw === false || strlen($raw) < SODIUM_CRYPTO_SECRETBOX_NONCEBYTES + SODIUM_CRYPTO_SECRETBOX_MACBYTES) {
            throw new SecretDecryptionException('The stored value is damaged.');
        }

        $plain = sodium_crypto_secretbox_open(
            substr($raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES),
            substr($raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES),
            $this->key,
        );
        if ($plain === false) {
            throw new SecretDecryptionException('The stored value cannot be decrypted: the encryption key changed, or the value was altered.');
        }

        return $plain;
    }
}
