<?php

namespace Give\Tests\Unit\Packaging;

use FilesystemIterator;
use Give\Tests\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * The plugin zip is built with pup, which reads `.distignore` as unanchored patterns: a line with
 * no leading slash or dot matches anywhere in a path. `build.php` once dropped
 * `DonationCountersRebuild.php` from the zip that way, and the counters job failed on a site with
 * "class not found". Every pattern that could do that must be pinned to the plugin root.
 *
 * @since TBD
 */
final class DistIgnoreTest extends TestCase
{
    /**
     * @since TBD
     */
    public function testNoLoosePatternExcludesPluginCode(): void
    {
        $root = dirname(GIVE_PLUGIN_FILE) . '/';
        $patterns = $this->loosePatterns($root . '.distignore');
        $excluded = [];

        foreach (['src', 'includes'] as $folder) {
            $files = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($root . $folder, FilesystemIterator::SKIP_DOTS)
            );

            foreach ($files as $file) {
                if ($file->getExtension() !== 'php') {
                    continue;
                }

                foreach ($patterns as $pattern) {
                    if (strpos($file->getPathname(), $pattern) !== false) {
                        $excluded[] = "{$pattern} drops " . substr($file->getPathname(), strlen($root));
                    }
                }
            }
        }

        $this->assertSame([], $excluded, 'Anchor these .distignore lines with a leading slash.');
    }

    /**
     * @since TBD
     *
     * @return string[]
     */
    private function loosePatterns(string $distIgnorePath): array
    {
        $lines = array_map('trim', file($distIgnorePath));

        return array_values(array_filter($lines, static function (string $line): bool {
            return $line !== ''
                && strpos('/#.', $line[0]) === false
                && strpos($line, '*') === false
                && substr($line, -4) === '.php';
        }));
    }
}
