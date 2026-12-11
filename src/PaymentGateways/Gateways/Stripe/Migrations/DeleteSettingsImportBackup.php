<?php

namespace Give\PaymentGateways\Gateways\Stripe\Migrations;

use Give\Framework\Migrations\Contracts\Migration;

/**
 * Deletes the copy of the GiveWP settings that the settings import saves before it imports. Copies
 * saved before the Stripe secret keys were stored encrypted hold those keys without encryption.
 *
 * @since 4.21.0.1
 */
class DeleteSettingsImportBackup extends Migration
{
    /**
     * @inheritDoc
     *
     * @since 4.21.0.1
     */
    public static function id(): string
    {
        return 'delete_settings_import_backup';
    }

    /**
     * @inheritDoc
     *
     * @since 4.21.0.1
     */
    public static function title(): string
    {
        return __('Delete the settings import backup', 'give');
    }

    /**
     * @inheritDoc
     *
     * @since 4.21.0.1
     */
    public static function timestamp()
    {
        return strtotime('2026-12-11 00:00:00');
    }

    /**
     * @inheritDoc
     *
     * @since 4.21.0.1
     */
    public function run()
    {
        delete_option('give_settings_old');
    }
}
