<?php

namespace Give\Tests\Unit\Framework\Support;

use Give\Framework\Support\Encryption;
use Give\Tests\TestCase;
use Give\Tests\TestTraits\OverridesEncryptionConstants;

/**
 * @since TBD
 *
 * @covers \Give\Framework\Support\Encryption
 */
final class EncryptionTest extends TestCase
{
    use OverridesEncryptionConstants;

    /**
     * @since TBD
     */
    public function tearDown(): void
    {
        $this->restoreEncryptionConstants();
        remove_all_filters('salt');

        parent::tearDown();
    }

    /**
     * @since TBD
     */
    public function testEncryptedValueDecryptsToTheOriginal(): void
    {
        $encrypted = Encryption::encrypt('sk_test_abc123', 'live_secret_key');

        $this->assertIsString($encrypted);
        $this->assertStringStartsWith(Encryption::PREFIX, $encrypted);
        $this->assertStringNotContainsString('sk_test_abc123', $encrypted);
        $this->assertTrue(Encryption::isEncrypted($encrypted));
        $this->assertSame('sk_test_abc123', Encryption::decrypt($encrypted, 'live_secret_key'));
    }

    /**
     * @since TBD
     */
    public function testEachEncryptionUsesANewNonce(): void
    {
        $this->assertNotSame(
            Encryption::encrypt('sk_test_abc123', 'live_secret_key'),
            Encryption::encrypt('sk_test_abc123', 'live_secret_key')
        );
    }

    /**
     * @since TBD
     */
    public function testValueDoesNotDecryptInAnotherContext(): void
    {
        $encrypted = Encryption::encrypt('sk_test_abc123', 'live_secret_key');

        $this->assertNull(Encryption::decrypt($encrypted, 'test_secret_key'));
    }

    /**
     * @since TBD
     */
    public function testChangedValueDoesNotDecrypt(): void
    {
        $encrypted = Encryption::encrypt('sk_test_abc123', 'live_secret_key');
        $decoded = base64_decode(substr($encrypted, strlen(Encryption::PREFIX)), true);
        $decoded[30] = chr(ord($decoded[30]) ^ 1);
        $tampered = Encryption::PREFIX . base64_encode($decoded);

        $this->assertNull(Encryption::decrypt($tampered, 'live_secret_key'));
        $this->assertNull(Encryption::decrypt(Encryption::PREFIX . 'not base64!', 'live_secret_key'));
        $this->assertNull(Encryption::decrypt(Encryption::PREFIX . base64_encode('short'), 'live_secret_key'));
    }

    /**
     * @since TBD
     */
    public function testValueDoesNotDecryptAfterTheSaltChanges(): void
    {
        $encrypted = Encryption::encrypt('sk_test_abc123', 'live_secret_key');

        $this->changeSalt();

        $this->assertNull(Encryption::decrypt($encrypted, 'live_secret_key'));

        remove_all_filters('salt');

        $this->assertSame('sk_test_abc123', Encryption::decrypt($encrypted, 'live_secret_key'));
    }

    /**
     * @since TBD
     */
    public function testValueWithoutThePrefixIsNotEncrypted(): void
    {
        $this->assertFalse(Encryption::isEncrypted('sk_test_abc123'));
        $this->assertFalse(Encryption::isEncrypted(null));
        $this->assertFalse(Encryption::isEncrypted(['givewp_encrypted_v1:']));
        $this->assertNull(Encryption::decrypt('sk_test_abc123', 'live_secret_key'));
    }

    /**
     * @since TBD
     */
    public function testValueEncryptedWithTheOnlyKeyNeedsNoReencryption(): void
    {
        $encrypted = Encryption::encrypt('sk_test_abc123', 'live_secret_key');

        $this->assertNull(Encryption::reencrypt($encrypted, 'live_secret_key'));
    }

    /**
     * @since TBD
     */
    public function testKeyConstantBecomesThePrimaryKeyAndSaltValuesStayReadable(): void
    {
        $withSalt = Encryption::encrypt('sk_test_abc123', 'live_secret_key');

        $this->defineEncryptionConstant('keyConstant', 'a-key-from-wp-config');

        $this->assertSame('sk_test_abc123', Encryption::decrypt($withSalt, 'live_secret_key'));

        $reencrypted = Encryption::reencrypt($withSalt, 'live_secret_key');

        $this->assertIsString($reencrypted);
        $this->assertNull(Encryption::reencrypt($reencrypted, 'live_secret_key'));

        $this->changeSalt();

        $this->assertSame('sk_test_abc123', Encryption::decrypt($reencrypted, 'live_secret_key'));
        $this->assertNull(Encryption::decrypt($withSalt, 'live_secret_key'));
    }

    /**
     * @since TBD
     */
    public function testDisableConstantTurnsEncryptionOff(): void
    {
        $this->assertTrue(Encryption::isEnabled());

        $this->defineEncryptionConstant('disableConstant', true);

        $this->assertFalse(Encryption::isEnabled());
    }

    /**
     * @since TBD
     */
    public function testBlankKeyConstantIsIgnored(): void
    {
        $withSalt = Encryption::encrypt('sk_test_abc123', 'live_secret_key');

        $this->defineEncryptionConstant('keyConstant', '  ');

        $this->assertNull(Encryption::reencrypt($withSalt, 'live_secret_key'));
        $this->assertSame('sk_test_abc123', Encryption::decrypt($withSalt, 'live_secret_key'));
    }

    /**
     * @since TBD
     */
    private function changeSalt(): void
    {
        add_filter(
            'salt',
            static function () {
                return 'a-different-salt';
            }
        );
    }
}
