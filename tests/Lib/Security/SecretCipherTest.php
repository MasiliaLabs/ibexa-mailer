<?php

declare(strict_types=1);

namespace Masilia\IbexaMailer\Tests\Lib\Security;

use Masilia\IbexaMailer\Security\SecretCipher;
use Masilia\IbexaMailer\Security\SecretConfigurationException;
use Masilia\IbexaMailer\Security\SecretDecryptionException;
use PHPUnit\Framework\TestCase;

final class SecretCipherTest extends TestCase
{
    public function testASecretComesBackAsItWentIn(): void
    {
        $cipher = SecretCipher::fromConfiguration(null, 'app-secret');

        $stored = $cipher->encrypt('p@ss:w/ord%');

        self::assertStringStartsWith('enc:v1:', $stored);
        self::assertStringNotContainsString('p@ss', $stored);
        self::assertTrue(SecretCipher::isEncrypted($stored));
        self::assertSame('p@ss:w/ord%', $cipher->decrypt($stored));
    }

    public function testTwoEncryptionsOfTheSameSecretDiffer(): void
    {
        $cipher = SecretCipher::fromConfiguration(null, 'app-secret');

        self::assertNotSame($cipher->encrypt('same'), $cipher->encrypt('same'));
    }

    public function testAnotherKeyCannotReadIt(): void
    {
        $stored = SecretCipher::fromConfiguration(null, 'app-secret')->encrypt('secret');

        $this->expectException(SecretDecryptionException::class);
        SecretCipher::fromConfiguration(null, 'another-secret')->decrypt($stored);
    }

    public function testTheDerivedKeyIsTheSameForTheSameApplicationSecret(): void
    {
        $stored = SecretCipher::fromConfiguration('', 'app-secret')->encrypt('secret');

        self::assertSame('secret', SecretCipher::fromConfiguration(null, 'app-secret')->decrypt($stored));
    }

    public function testAConfiguredKeyIsUsedInsteadOfTheDerivedOne(): void
    {
        $key = base64_encode(random_bytes(32));
        $stored = SecretCipher::fromConfiguration($key, 'app-secret')->encrypt('secret');

        self::assertSame('secret', SecretCipher::fromConfiguration($key, 'a-changed-app-secret')->decrypt($stored));
        $this->expectException(SecretDecryptionException::class);
        SecretCipher::fromConfiguration(null, 'app-secret')->decrypt($stored);
    }

    public function testAKeyThatIsNotBase64Of32BytesIsRefusedWithTheWayToMakeOne(): void
    {
        $this->expectException(SecretConfigurationException::class);
        $this->expectExceptionMessage('base64_encode(random_bytes(32))');
        SecretCipher::fromConfiguration(base64_encode('too short'), 'app-secret');
    }

    public function testWithoutAKeyNorAnApplicationSecretThereIsNothingToEncryptWith(): void
    {
        $this->expectException(SecretConfigurationException::class);
        SecretCipher::fromConfiguration(null, '');
    }

    public function testAnAlteredOrPlainValueIsRefused(): void
    {
        $cipher = SecretCipher::fromConfiguration(null, 'app-secret');
        $stored = $cipher->encrypt('secret');
        $altered = substr($stored, 0, -2).(str_ends_with($stored, 'A') ? 'B' : 'A').'=';

        self::assertFalse(SecretCipher::isEncrypted('plain'));
        foreach (['plain', 'enc:v1:not base64!', 'enc:v1:'.base64_encode('short'), $altered] as $value) {
            try {
                $cipher->decrypt($value);
                self::fail('Decrypted: '.$value);
            } catch (SecretDecryptionException) {
                $this->addToAssertionCount(1);
            }
        }
    }
}
