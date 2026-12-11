<?php

namespace Give\Tests\TestTraits;

use Give\Framework\Support\Encryption;
use ReflectionProperty;

/**
 * Points the encryption constants at constants defined for one test, since a defined constant cannot
 * be removed. Call restoreEncryptionConstants() in tearDown().
 *
 * @since TBD
 */
trait OverridesEncryptionConstants
{
    /**
     * @since TBD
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
     * @since TBD
     */
    private function restoreEncryptionConstants(): void
    {
        $this->encryptionProperty('keyConstant')->setValue(null, 'GIVE_ENCRYPTION_KEY');
        $this->encryptionProperty('disableConstant')->setValue(null, 'GIVE_DISABLE_ENCRYPTION');
    }

    /**
     * @since TBD
     */
    private function encryptionProperty(string $property): ReflectionProperty
    {
        $reflection = new ReflectionProperty(Encryption::class, $property);
        $reflection->setAccessible(true);

        return $reflection;
    }
}
