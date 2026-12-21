<?php

namespace Give\Settings\Migrations;

use Give\Framework\Migrations\Contracts\Migration;
use Give\Log\Log;

/**
 * Deletes the settings files that earlier versions of the settings import left in the uploads directory.
 *
 * Those files are named after the settings export file, "give-export-settings-<month>-<year>.json", with
 * a number added when the name was already taken.
 *
 * @since 4.21.1.1
 */
class DeleteImportedSettingsFiles extends Migration
{
    /**
     * @inheritDoc
     *
     * @since 4.21.1.1
     */
    public static function id(): string
    {
        return 'delete_imported_settings_files';
    }

    /**
     * @inheritDoc
     *
     * @since 4.21.1.1
     */
    public static function title(): string
    {
        return __('Delete imported settings files from the uploads directory', 'give');
    }

    /**
     * @inheritDoc
     *
     * @since 4.21.1.1
     */
    public static function timestamp()
    {
        return strtotime('2026-12-16 00:00:00');
    }

    /**
     * A file that cannot be deleted is logged, not thrown: a failed migration stops every later migration, and
     * running this one again cannot delete a file that PHP is not allowed to delete.
     *
     * @inheritDoc
     *
     * @since 4.21.1.1
     */
    public function run()
    {
        $uploads = wp_upload_dir(null, false);

        if (empty($uploads['basedir'])) {
            return;
        }

        $baseDir = addcslashes(untrailingslashit($uploads['basedir']), '*?[]\\');
        $name = 'give-export-settings-*.json';

        $files = array_merge(
            glob("$baseDir/$name") ?: [],
            glob("$baseDir/*/*/$name") ?: []
        );

        $remaining = [];

        foreach ($files as $file) {
            wp_delete_file($file);
            clearstatcache(true, $file);

            if (file_exists($file)) {
                $remaining[] = $file;
            }
        }

        if ($remaining) {
            Log::warning(
                'Could not delete imported settings files from the uploads directory. Delete them manually.',
                ['files' => $remaining]
            );
        }
    }
}
