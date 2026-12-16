<?php

declare(strict_types=1);

namespace Give\Tests\Unit\VendorOverrides\Harbor;

use Give\Tests\TestCase;
use Give\Tests\TestTraits\RefreshDatabase;
use Give\Tests\Unit\License\TestTraits\HasLicenseData;
use Give\License\PremiumAddonsListManager;
use Give\License\ValueObjects\LicenseOptionKeys;

/**
 * Tests that legacy license functions correctly defer to Harbor when a unified
 * license is active, while continuing to serve users who have legacy licenses.
 *
 * @since 4.15.0
 */
class TestLegacyLicenseCompatibility extends TestCase
{
    use HasLicenseData;
    use RefreshDatabase;

    /**
     * @since 4.15.0
     */
    public function setUp(): void
    {
        parent::setUp();

        HarborStubs::reset();
    }

    /**
     * @since 4.15.0
     */
    public function tearDown(): void
    {
        HarborStubs::reset();

        parent::tearDown();
    }

    /**
     * @since 4.15.0
     */
    private function setHarborProductActive(bool $active): void
    {
        HarborStubs::$productActive = $active;
    }

    /**
     * @since 4.15.0
     *
     * @param string[] $slugs Add-on slugs available via Harbor.
     */
    private function setHarborFeatureAvailable(array $slugs): void
    {
        HarborStubs::$availableFeatures = $slugs;
    }

    // -------------------------------------------------------------------------
    // give_check_addon_updates
    // -------------------------------------------------------------------------

    /**
     * New Harbor customer with no legacy licenses: update check should be skipped.
     *
     * @since 4.15.0
     */
    public function testCheckAddonUpdatesReturnsEarlyWhenHarborActiveAndNoLegacyLicenses(): void
    {
        $this->setHarborProductActive(true);

        $transient = new \stdClass();
        $transient->checked = ['some-plugin/plugin.php' => '1.0.0'];

        $result = give_check_addon_updates($transient);

        $this->assertSame($transient, $result, 'Transient should be returned unchanged when Harbor is active and no legacy licenses exist');
    }

    /**
     * Mixed customer: Harbor active but legacy licenses still exist.
     * Update check must continue running for the legacy-licensed add-ons.
     *
     * @since 4.15.0
     */
    public function testCheckAddonUpdatesRunsNormallyWhenLegacyLicensesExist(): void
    {
        $this->setHarborProductActive(true);

        update_option(LicenseOptionKeys::LICENSES, [
            'license-key-1234567890' => $this->getRawLicenseData(),
        ]);

        // The function will reach give_refresh_licenses internally (no cached
        // give_get_versions), which returns [] without making an HTTP call
        // because the legacy API request will fail in the test environment.
        // What matters is that give_check_addon_updates does NOT return early.
        $transient = new \stdClass();
        $called = false;

        add_filter('pre_http_request', static function () use (&$called) {
            $called = true;
            return new \WP_Error('test', 'Blocked HTTP in tests');
        }, 10, 3);

        give_check_addon_updates($transient);

        remove_all_filters('pre_http_request');

        $this->assertTrue($called, 'Legacy license API should be called when legacy licenses exist');
    }

    // -------------------------------------------------------------------------
    // give_refresh_licenses
    // -------------------------------------------------------------------------

    /**
     * New Harbor customer: refresh should be skipped entirely.
     *
     * @since 4.15.0
     */
    public function testRefreshLicensesReturnsEarlyWhenHarborActiveAndNoLegacyLicenses(): void
    {
        $this->setHarborProductActive(true);

        $httpCalled = false;
        add_filter('pre_http_request', static function () use (&$httpCalled) {
            $httpCalled = true;
            return new \WP_Error('test', 'Blocked HTTP in tests');
        }, 10, 3);

        $result = give_refresh_licenses();

        remove_all_filters('pre_http_request');

        $this->assertSame([], $result, 'Should return empty array without calling the legacy API');
        $this->assertFalse($httpCalled, 'Legacy license API should not be called when Harbor is active and no legacy licenses exist');
    }

    /**
     * Mixed customer: Harbor active but legacy licenses exist.
     * Refresh must still call the legacy API to update those licenses.
     *
     * @since 4.15.0
     */
    public function testRefreshLicensesCallsApiWhenLegacyLicensesExist(): void
    {
        $this->setHarborProductActive(true);

        update_option(LicenseOptionKeys::LICENSES, [
            'license-key-1234567890' => $this->getRawLicenseData(),
        ]);

        $httpCalled = false;
        add_filter('pre_http_request', static function () use (&$httpCalled) {
            $httpCalled = true;
            return new \WP_Error('test', 'Blocked HTTP in tests');
        }, 10, 3);

        give_refresh_licenses();

        remove_all_filters('pre_http_request');

        $this->assertTrue($httpCalled, 'Legacy license API should be called when legacy licenses exist');
    }

    // -------------------------------------------------------------------------
    // Give_License::get_license_by_plugin_dirname
    // -------------------------------------------------------------------------

    /**
     * Add-on covered by Harbor with no legacy license should be reported as licensed.
     *
     * @since 4.19.0 Harbor knows the add-on by its catalog slug, not its plugin dirname.
     * @since 4.15.0
     */
    public function testGetLicenseByPluginDirnameReturnsValidWhenHarborCoversAddon(): void
    {
        $this->setHarborFeatureAvailable(['give-recurring-donations']);

        $result = \Give_License::get_license_by_plugin_dirname('give-recurring');

        $this->assertNotEmpty($result, 'Should return a non-empty license array for Harbor-covered add-on');
        $this->assertSame('valid', $result['license'], 'License status should be valid for Harbor-covered add-on');
    }

    /**
     * @since 4.19.0
     */
    public function testGetLicenseByPluginDirnameReturnsValidWhenCatalogSlugMatchesDirname(): void
    {
        $this->setHarborFeatureAvailable(['give-fee-recovery']);

        $result = \Give_License::get_license_by_plugin_dirname('give-fee-recovery');

        $this->assertSame('valid', $result['license']);
    }

    /**
     * Add-ons construct Give_License on plugins_loaded, before translations may load, so the
     * constructor must not resolve Harbor features.
     *
     * @since 4.21.1
     */
    public function testConstructorDoesNotCheckHarbor(): void
    {
        set_current_screen('dashboard');
        $licensedAddons = new \ReflectionProperty(\Give_License::class, 'licensed_addons');
        $licensedAddons->setAccessible(true);
        $before = $licensedAddons->getValue();

        // Restored even if the constructor throws, so later tests do not inherit is_admin().
        try {
            new \Give_License(WP_PLUGIN_DIR . '/give-recurring/give-recurring.php', 'Recurring Donations', '2.0.0', 'GiveWP');
        } finally {
            $licensedAddons->setValue(null, $before);
            set_current_screen('front');
        }

        $this->assertSame(0, HarborStubs::$featureChecks);
    }

    /**
     * @since 4.19.0
     */
    public function testLicensesTabShowsHarborCoveredAddonAsLicensed(): void
    {
        $this->setHarborFeatureAvailable(['give-recurring-donations']);

        $html = \Give_License::html_by_plugin([
            'Dir'       => 'give-recurring',
            'Name'      => 'Give - Recurring Donations',
            'Version'   => '2.20.1',
            'Status'    => 'active',
            'PluginURI' => 'https://givewp.com/addons/recurring-donations/',
        ]);

        $this->assertStringContainsString('Licensed through your Liquid Web license', $html);
        $this->assertStringNotContainsString('License is inactive', $html);
    }

    /**
     * Add-on not covered by either legacy or Harbor should be reported as unlicensed.
     *
     * @since 4.15.0
     */
    public function testGetLicenseByPluginDirnameReturnsEmptyWhenNotCovered(): void
    {
        $this->setHarborFeatureAvailable([]);

        $result = \Give_License::get_license_by_plugin_dirname('give-recurring');

        $this->assertEmpty($result, 'Should return empty array when add-on is not covered by legacy or Harbor');
    }

    /**
     * Legacy license takes precedence over Harbor stub when both cover the same add-on.
     *
     * @since 4.15.0
     */
    public function testGetLicenseByPluginDirnamePreservesLegacyLicenseWhenBothExist(): void
    {
        $this->setHarborFeatureAvailable(['give-stripe']);

        update_option(LicenseOptionKeys::LICENSES, [
            'license-key-1234567890' => $this->getRawLicenseData(['plugin_slug' => 'give-stripe']),
        ]);

        $result = \Give_License::get_license_by_plugin_dirname('give-stripe');

        $this->assertArrayHasKey('license_key', $result, 'Legacy license data should be returned when a legacy license exists');
        $this->assertSame('license-key-1234567890', $result['license_key']);
    }

    /**
     * @since 4.19.0
     */
    public function testGetLicenseByPluginDirnamePrefersHarborOverExpiredLegacyLicense(): void
    {
        $this->setHarborFeatureAvailable(['give-stripe-gateway']);

        update_option(LicenseOptionKeys::LICENSES, [
            'license-key-1234567890' => $this->getRawLicenseData(['plugin_slug' => 'give-stripe', 'license' => 'expired']),
        ]);

        $result = \Give_License::get_license_by_plugin_dirname('give-stripe');

        $this->assertSame(['license' => 'valid'], $result);
    }

    /**
     * @since 4.19.0
     */
    public function testGetLicenseByPluginDirnameKeepsExpiredLegacyLicenseWhenHarborDoesNotCoverAddon(): void
    {
        $this->setHarborFeatureAvailable([]);

        update_option(LicenseOptionKeys::LICENSES, [
            'license-key-1234567890' => $this->getRawLicenseData(['plugin_slug' => 'give-stripe', 'license' => 'expired']),
        ]);

        $result = \Give_License::get_license_by_plugin_dirname('give-stripe');

        $this->assertSame('expired', $result['license']);
    }

    /**
     * @since 4.19.0
     */
    public function testLicensesTabMovesHarborCoveredAddonOutOfExpiredAllAccessPass(): void
    {
        require_once ABSPATH . 'wp-admin/includes/plugin.php';
        require_once GIVE_PLUGIN_DIR . 'includes/admin/misc-functions.php';

        $this->setHarborFeatureAvailable(['give-pdf-receipts']);

        update_option(LicenseOptionKeys::LICENSES, [
            'license-key-1234567890' => $this->getRawLicenseData(['is_all_access_pass' => true, 'license' => 'expired']),
        ]);

        // Seeds the installed plugin list and the premium add-on list without touching the filesystem or the API.
        wp_cache_set('plugins', ['' => [
            'give-pdf-receipts/give-pdf-receipts.php' => [
                'Name'      => 'Give - PDF Receipts',
                'PluginURI' => 'https://givewp.com/addons/pdf-receipts/',
                'Version'   => '3.2.1',
                'Author'    => 'GiveWP',
            ],
        ]], 'plugins');
        give()->instance(PremiumAddonsListManager::class, new PremiumAddonsListManager());
        set_transient('give_premium_addons_ids', ['pdf-receipts'], HOUR_IN_SECONDS);

        $html = \Give_License::render_licenses_list();

        wp_cache_delete('plugins', 'plugins');
        delete_transient('give_premium_addons_ids');

        $this->assertStringContainsString('Licensed through your Liquid Web license', $html);
        $this->assertSame(1, substr_count($html, 'Changelog of Give - PDF Receipts'), 'The add-on should be listed once, not again under the expired pass');
        $this->assertStringContainsString('Manual Donations', $html, 'Uncovered add-ons should stay under the pass');
    }
}
