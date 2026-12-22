<?php

use PHPUnit\Framework\TestCase;

/**
 * Temporary directories and loading the plugin against the osTicket stubs.
 *
 * loadPlugin() defines osTicket's constants and the plugin keeps static
 * state, so a test that calls it must run in a separate process
 * (@runTestsInSeparateProcesses with @preserveGlobalState disabled).
 */
abstract class PluginTestCase extends TestCase
{
    /** @var string[] */
    private $tmpdirs = [];

    protected function tearDown(): void
    {
        foreach (array_reverse($this->tmpdirs) as $dir) {
            if (file_exists($dir)) {
                self::remove($dir);
            }
        }
        $this->tmpdirs = [];
    }

    protected function tmpdir(): string
    {
        $dir = sys_get_temp_dir() . '/wildcard-test-' . bin2hex(random_bytes(6));
        mkdir($dir);
        $this->tmpdirs[] = $dir;

        return $dir;
    }

    private static function remove(string $path): void
    {
        if (is_dir($path) && !is_link($path)) {
            chmod($path, 0755);
            foreach (array_diff(scandir($path), ['.', '..']) as $entry) {
                self::remove("$path/$entry");
            }
            rmdir($path);
        } else {
            unlink($path);
        }
    }

    /**
     * Load the plugin with osTicket's stubs. ROOT_DIR is a new empty
     * directory, PHP's error log a file in it.
     */
    protected function loadPlugin(): void
    {
        define('INCLUDE_DIR', __DIR__ . '/stubs/');
        define('ROOT_DIR', $this->tmpdir() . '/');
        require_once __DIR__ . '/stubs/class.osticket.php';
        require_once __DIR__ . '/../class.ApiKeyWildcard.php';
        require_once __DIR__ . '/../api.wildcard.inc.php';
        ini_set('error_log', ROOT_DIR . 'error.log');
    }

    /** Version in plugin.php */
    protected function version(): string
    {
        return (include __DIR__ . '/../plugin.php')['version'];
    }

    /** How often a text occurs in PHP's error log */
    protected function logged(string $text): int
    {
        return substr_count((string) @file_get_contents(ROOT_DIR . 'error.log'), $text);
    }
}
