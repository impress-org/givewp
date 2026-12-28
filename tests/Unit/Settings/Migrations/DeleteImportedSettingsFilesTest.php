<?php

namespace Give\Tests\Unit\Settings\Migrations;

use Give\Framework\Database\DB;
use Give\Settings\Migrations\DeleteImportedSettingsFiles;
use Give\Tests\TestCase;

/**
 * @since 4.21.1.1
 *
 * @covers \Give\Settings\Migrations\DeleteImportedSettingsFiles
 */
final class DeleteImportedSettingsFilesTest extends TestCase
{
    /**
     * @var string[]
     */
    private $created = [];

    /**
     * @since 4.21.1.1
     */
    public function tearDown(): void
    {
        foreach ($this->created as $file) {
            @unlink($file);
        }

        parent::tearDown();
    }

    /**
     * Settings files that earlier imports left in the month folders are deleted, including the numbered copies.
     *
     * @since 4.21.1.1
     */
    public function testDeletesSettingsFilesLeftInTheMonthFolders(): void
    {
        $files = [
            $this->createUpload('2026/12/give-export-settings-12-2026.json'),
            $this->createUpload('2026/12/give-export-settings-12-2026-1.json'),
            $this->createUpload('2025/03/give-export-settings-3-2025.json'),
        ];

        (new DeleteImportedSettingsFiles())->run();

        foreach ($files as $file) {
            $this->assertFileDoesNotExist($file);
        }
    }

    /**
     * Settings files left in the uploads directory itself, when it is not organized into month folders, are deleted.
     *
     * @since 4.21.1.1
     */
    public function testDeletesSettingsFilesLeftInTheUploadsDirectory(): void
    {
        $file = $this->createUpload('give-export-settings-12-2026.json');

        (new DeleteImportedSettingsFiles())->run();

        $this->assertFileDoesNotExist($file);
    }

    /**
     * Other files in the uploads directory are kept.
     *
     * @since 4.21.1.1
     */
    public function testKeepsOtherUploads(): void
    {
        $files = [
            $this->createUpload('2026/12/photo.jpg'),
            $this->createUpload('2026/12/other-export-12-2026.json'),
            $this->createUpload('give-export-donations-12-2026.csv'),
        ];

        (new DeleteImportedSettingsFiles())->run();

        foreach ($files as $file) {
            $this->assertFileExists($file);
        }
    }

    /**
     * A file that cannot be deleted is logged and does not stop the migration.
     *
     * @since 4.21.1.1
     */
    public function testLogsFilesThatCannotBeDeleted(): void
    {
        $file = $this->createUpload('2026/12/give-export-settings-12-2026.json');
        $other = $this->createUpload('2026/12/give-export-settings-12-2026-1.json');

        $logCount = DB::table('give_log')->count();

        $keep = static function ($path) use ($file) {
            return $path === $file ? '' : $path;
        };
        add_filter('wp_delete_file', $keep);

        try {
            (new DeleteImportedSettingsFiles())->run();
        } finally {
            remove_filter('wp_delete_file', $keep);
        }

        $this->assertFileExists($file);
        $this->assertFileDoesNotExist($other);
        $this->assertSame($logCount + 1, DB::table('give_log')->count());
    }

    /**
     * @since 4.21.1.1
     */
    private function createUpload(string $relativePath, string $contents = '{"currency":"USD"}'): string
    {
        $uploads = wp_upload_dir(null, false);
        $path = $uploads['basedir'] . '/' . $relativePath;

        wp_mkdir_p(dirname($path));
        file_put_contents($path, $contents);

        $this->created[] = $path;

        return $path;
    }
}
