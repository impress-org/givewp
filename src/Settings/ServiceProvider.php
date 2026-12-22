<?php

namespace Give\Settings;

use Give\Framework\Migrations\MigrationsRegister;
use Give\Helpers\Hooks;
use Give\ServiceProviders\ServiceProvider as ServiceProviderInterface;
use Give\Settings\DonationForms\Actions\SanitizeCustomFormStyles;
use Give\Settings\Migrations\DeleteImportedSettingsFiles;
use Give\Settings\Security\Actions\RegisterPage;
use Give\Settings\Security\Actions\RegisterSection;
use Give\Settings\Security\Actions\RegisterSettings;

/**
 * Class ServiceProvider
 *
 * @since 3.17.0
 */
class ServiceProvider implements ServiceProviderInterface
{
    /**
     * @since 3.17.0
     */
    public function register()
    {
    }

    /**
     * @since 4.21.1.1 Register the DeleteImportedSettingsFiles migration
     * @since 3.17.0
     */
    public function boot()
    {
        $this->registerSecuritySettings();
        $this->registerMigrations();
    }

    /**
     * @since 4.21.1.1
     */
    private function registerMigrations(): void
    {
        give(MigrationsRegister::class)->addMigrations([
            DeleteImportedSettingsFiles::class,
        ]);
    }

    /**
     * @since 4.5.0 Add custom form styles sanitization
     * @since 3.17.0
     */
    private function registerSecuritySettings(): void
    {
        Hooks::addFilter('give-settings_get_settings_pages', RegisterPage::class);
        Hooks::addFilter('give_get_sections_security', RegisterSection::class);
        Hooks::addFilter('give_get_settings_security', RegisterSettings::class);
        Hooks::addFilter('give_admin_settings_sanitize_option', SanitizeCustomFormStyles::class, '__invoke', 10, 3);
    }
}
