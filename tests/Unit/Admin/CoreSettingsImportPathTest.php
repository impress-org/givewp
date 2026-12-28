<?php

namespace Give\Tests\Unit\Admin;

use FilesystemIterator;
use Give\Tests\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use WPDieException;

/**
 * Covers how the core settings import keeps and reads the uploaded settings file.
 *
 * @since 4.19.0.1
 *
 * @covers ::give_store_core_settings_json
 * @covers ::give_get_core_settings_json
 * @covers ::give_delete_core_settings_json
 * @covers ::give_core_settings_import_callback
 */
final class CoreSettingsImportPathTest extends TestCase
{
    /**
     * @var string
     */
    private $uploadDir;

    /**
     * @since 4.19.0.1
     */
    public function setUp(): void
    {
        parent::setUp();

        if (!function_exists('give_get_core_settings_json')) {
            require_once GIVE_PLUGIN_DIR . 'includes/misc-functions.php';
        }

        if (!function_exists('give_core_settings_import_callback')) {
            require_once GIVE_PLUGIN_DIR . 'includes/admin/admin-actions.php';
        }

        if (!function_exists('give_import_page_url')) {
            require_once GIVE_PLUGIN_DIR . 'includes/admin/import-functions.php';
        }

        if (!class_exists('Give_Admin_Settings')) {
            require_once GIVE_PLUGIN_DIR . 'includes/admin/class-admin-settings.php';
        }

        $uploads = wp_upload_dir();
        $this->uploadDir = $uploads['path'];
        wp_mkdir_p($this->uploadDir);

        // wp_send_json_* calls wp_die() only when wp_doing_ajax() is true.
        add_filter('wp_doing_ajax', '__return_true');
        add_filter('wp_die_ajax_handler', [$this, 'get_wp_die_handler'], 11);
        add_filter('wp_die_json_handler', [$this, 'get_wp_die_handler'], 11);
        add_filter('wp_die_handler', [$this, 'get_wp_die_handler'], 11);
    }

    /**
     * @since 4.19.0.1
     */
    public function tearDown(): void
    {
        $_POST = [];
        $_REQUEST = [];

        remove_filter('wp_doing_ajax', '__return_true');
        remove_filter('wp_die_ajax_handler', [$this, 'get_wp_die_handler'], 11);
        remove_filter('wp_die_json_handler', [$this, 'get_wp_die_handler'], 11);
        remove_filter('wp_die_handler', [$this, 'get_wp_die_handler'], 11);

        parent::tearDown();
    }

    /**
     * Stored contents are read back with the token returned when they were stored.
     *
     * @since 4.21.1.1
     */
    public function testReadsStoredContentsWithTheirToken(): void
    {
        $contents = wp_json_encode(['currency' => 'USD']);

        $token = give_store_core_settings_json($contents);

        $this->assertSame($contents, give_get_core_settings_json($token));
    }

    /**
     * Storing the contents does not create a file in the uploads directory.
     *
     * @since 4.21.1.1
     */
    public function testStoringContentsLeavesTheUploadsDirectoryUnchanged(): void
    {
        $uploads = wp_upload_dir();
        $before = $this->listFiles($uploads['basedir']);

        give_store_core_settings_json(wp_json_encode(['currency' => 'USD']));

        $this->assertSame($before, $this->listFiles($uploads['basedir']));
    }

    /**
     * Every token is different, so a token cannot be guessed from an earlier one.
     *
     * @since 4.21.1.1
     */
    public function testEachStoredFileGetsADifferentToken(): void
    {
        $first = give_store_core_settings_json('{}');
        $second = give_store_core_settings_json('{}');

        $this->assertNotSame($first, $second);
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9]{32}$/', $first);
    }

    /**
     * A token that was never issued, a malformed token or a file name is refused.
     *
     * @since 4.21.1.1
     */
    public function testRejectsTokensThatWereNotIssued(): void
    {
        $fileName = 'give-export-settings-12-2026.json';
        file_put_contents($this->uploadDir . '/' . $fileName, '{"currency":"USD"}');

        try {
            $this->assertFalse(give_get_core_settings_json($fileName));
            $this->assertFalse(give_get_core_settings_json('../' . $fileName));
            $this->assertFalse(give_get_core_settings_json(str_repeat('a', 32)));
            $this->assertFalse(give_get_core_settings_json(''));
            $this->assertFalse(give_get_core_settings_json(null));
        } finally {
            @unlink($this->uploadDir . '/' . $fileName);
        }
    }

    /**
     * Deleted contents can no longer be read.
     *
     * @since 4.21.1.1
     */
    public function testDeletedContentsCannotBeRead(): void
    {
        $token = give_store_core_settings_json('{"currency":"USD"}');

        give_delete_core_settings_json($token);

        $this->assertFalse(give_get_core_settings_json($token));
    }

    /**
     * Importing a file that does not decode to an array leaves the stored settings untouched.
     *
     * @since 4.19.0.1
     */
    public function testNonJsonImportDoesNotReplaceSettings(): void
    {
        $settings = ['currency' => 'USD', 'base_country' => 'US'];
        update_option('give_settings', $settings);

        $token = give_store_core_settings_json('this is not json');

        $this->runImport($token, 'replace');

        $this->assertSame($settings, get_option('give_settings'));
    }

    /**
     * A successful import saves the settings from the stored contents and discards them.
     *
     * @since 4.21.1.1
     */
    public function testImportSavesTheStoredSettingsAndDiscardsThem(): void
    {
        update_option('give_settings', ['currency' => 'USD', 'base_country' => 'US']);

        $token = give_store_core_settings_json(wp_json_encode(['currency' => 'EUR', 'base_country' => 'US']));

        $this->runImport($token, 'replace');

        $this->assertSame('EUR', get_option('give_settings')['currency']);
        $this->assertFalse(give_get_core_settings_json($token));
    }

    /**
     * A failed import discards the stored contents too.
     *
     * @since 4.21.1.1
     */
    public function testFailedImportDiscardsTheStoredContents(): void
    {
        $token = give_store_core_settings_json('this is not json');

        $this->runImport($token, 'replace');

        $this->assertFalse(give_get_core_settings_json($token));
    }

    /**
     * Stored contents are used by one import only.
     *
     * @since 4.21.1.1
     */
    public function testStoredContentsCannotBeImportedTwice(): void
    {
        update_option('give_settings', ['currency' => 'USD', 'base_country' => 'US']);

        $token = give_store_core_settings_json(wp_json_encode(['currency' => 'EUR', 'base_country' => 'US']));

        $this->runImport($token, 'replace');
        update_option('give_settings', ['currency' => 'GBP', 'base_country' => 'US']);
        $this->runImport($token, 'replace');

        $this->assertSame('GBP', get_option('give_settings')['currency']);
    }

    /**
     * Runs the import step as a user who can manage the settings.
     *
     * @since 4.21.1.1
     */
    private function runImport(string $token, string $type): void
    {
        $user = $this->factory->user->create(['role' => 'give_manager']);
        wp_set_current_user($user);

        $_POST['_wpnonce'] = $_REQUEST['_wpnonce'] = wp_create_nonce('give_core_settings_import');
        $_POST['fields'] = 'file_name=' . $token . '&type=' . $type;

        try {
            give_core_settings_import_callback();
            $this->fail('Expected the handler to end the request.');
        } catch (WPDieException $e) {
            // Expected: wp_send_json() ends the request.
        }
    }

    /**
     * @since 4.21.1.1
     *
     * @return string[]
     */
    private function listFiles(string $directory): array
    {
        $files = [];

        $iterator = new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS);

        foreach (new RecursiveIteratorIterator($iterator) as $file) {
            $files[] = $file->getPathname();
        }

        sort($files);

        return $files;
    }
}
