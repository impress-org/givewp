<?php

namespace Give\Tests\Unit\Admin;

use Give\Tests\TestCase;
use Give_Import_Core_Settings;

/**
 * Covers how the core settings import reads the uploaded settings file.
 *
 * @since 4.21.1.1
 *
 * @covers \Give_Import_Core_Settings::upload_widget_settings_file
 */
final class CoreSettingsImportUploadTest extends TestCase
{
    /**
     * @var string
     */
    private $tmpFile;

    /**
     * @since 4.21.1.1
     */
    public function setUp(): void
    {
        parent::setUp();

        if (!function_exists('give_store_core_settings_json')) {
            require_once GIVE_PLUGIN_DIR . 'includes/misc-functions.php';
        }

        if (!class_exists('Give_Admin_Settings')) {
            require_once GIVE_PLUGIN_DIR . 'includes/admin/class-admin-settings.php';
        }

        if (!function_exists('give_get_current_setting_tab')) {
            require_once GIVE_PLUGIN_DIR . 'includes/admin/setting-page-functions.php';
        }

        if (!class_exists('Give_Import_Core_Settings')) {
            require_once GIVE_PLUGIN_DIR . 'includes/admin/tools/import/class-give-import-core-settings.php';
        }

        $this->tmpFile = wp_tempnam('settings-import');
    }

    /**
     * @since 4.21.1.1
     */
    public function tearDown(): void
    {
        unset($_FILES['json']);
        @unlink($this->tmpFile);

        parent::tearDown();
    }

    /**
     * A request without a file is refused.
     *
     * @since 4.21.1.1
     */
    public function testRefusesRequestWithoutFile(): void
    {
        unset($_FILES['json']);

        $this->assertArrayHasKey('error', Give_Import_Core_Settings::upload_widget_settings_file());
    }

    /**
     * A path that PHP did not receive as an upload is never read.
     *
     * @since 4.21.1.1
     */
    public function testRefusesFileThatWasNotUploaded(): void
    {
        file_put_contents($this->tmpFile, wp_json_encode(['currency' => 'USD']));

        $_FILES['json'] = [
            'name' => 'settings.json',
            'type' => 'application/json',
            'tmp_name' => $this->tmpFile,
            'error' => UPLOAD_ERR_OK,
            'size' => filesize($this->tmpFile),
        ];

        $this->assertArrayHasKey('error', Give_Import_Core_Settings::upload_widget_settings_file());
    }

    /**
     * An upload that failed in PHP is refused.
     *
     * @since 4.21.1.1
     */
    public function testRefusesFailedUpload(): void
    {
        $_FILES['json'] = [
            'name' => 'settings.json',
            'type' => 'application/json',
            'tmp_name' => '',
            'error' => UPLOAD_ERR_NO_FILE,
            'size' => 0,
        ];

        $this->assertArrayHasKey('error', Give_Import_Core_Settings::upload_widget_settings_file());
    }
}
