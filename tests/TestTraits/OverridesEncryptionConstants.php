<?php

namespace Give\Tests\TestTraits;

use Give\Framework\Support\Encryption;
use ReflectionProperty;

/**
 * Points the encryption constants at constants defined for one test, since a defined constant cannot
 * be removed. Call restoreEncryptionConstants() in tearDown().
 *
 * @since 4.21.0.1
 */
trait OverridesEncryptionConstants
{
    /**
     * @since 4.21.0.1
     *
     * @param string $property "keyConstant" or "disableConstant"
     * @param mixed  $value
     */
    private function defineEncryptionConstant(string $property, $value): void
    {
        $name = 'GIVEWP_TEST_' . strtoupper($property) . '_' . str_replace('.', '', uniqid('', true));
        define($name, $value);

        $this->encryptionProperty($property)->setValue(null, $name);
    }

    /**
     * @since 4.21.0.1
     */
    private function restoreEncryptionConstants(): void
    {
        $this->encryptionProperty('keyConstant')->setValue(null, 'GIVE_ENCRYPTION_KEY');
        $this->encryptionProperty('disableConstant')->setValue(null, 'GIVE_DISABLE_ENCRYPTION');
    }

    /**
     * @since 4.21.0.1
     */
    private function encryptionProperty(string $property): ReflectionProperty
    {
        $reflection = new ReflectionProperty(Encryption::class, $property);
        $reflection->setAccessible(true);

        return $reflection;
    }
}
