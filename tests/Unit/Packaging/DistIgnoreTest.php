<?php

namespace Give\Tests\Unit\Packaging;

use FilesystemIterator;
use Give\Tests\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * The plugin zip is built with pup, which reads `.distignore` as unanchored patterns: a line with
 * no leading slash or dot matches anywhere in a path. `build.php` once dropped a class whose file
 * name ended in "Rebuild.php" from the zip, and the job that used it failed on a site with
 * "class not found". No file in `src` or `includes` may contain a loose `.distignore` pattern.
 *
 * @since 4.21.0
 */
final class DistIgnoreTest extends TestCase
{
    /**
     * @since 4.21.0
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

        $this->assertSame([], $excluded, 'Rename these files, or anchor the .distignore lines with a leading slash.');
    }

    /**
     * @since 4.21.0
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
