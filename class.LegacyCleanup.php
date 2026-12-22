<?php
/**
 * LegacyCleanup
 *
 * Plugin versions up to 2.0.1 copied wildcard.php into osTicket's api/
 * directory and edited api/.htaccess. The route is now registered through
 * the 'api' signal, so these leftovers are no longer needed.
 *
 * This class only removes what the plugin itself put there. It never adds
 * anything and leaves files it does not recognise untouched.
 */
class LegacyCleanup
{
    /** @var string */
    private $apiDir;

    /**
     * @param string $apiDir osTicket's api/ directory
     */
    public function __construct(string $apiDir)
    {
        $this->apiDir = rtrim($apiDir, '/');
    }

    /**
     * Remove all leftovers.
     *
     * @return array List of errors (empty if nothing failed)
     */
    public function run(): array
    {
        return array_merge(
            $this->removeEndpointFile(),
            $this->cleanHtaccess()
        );
    }

    /**
     * Delete api/wildcard.php if it is the copy installed by this plugin.
     */
    private function removeEndpointFile(): array
    {
        $path = $this->apiDir . '/' . PluginConstants::LEGACY_ENDPOINT_FILE;
        if (!file_exists($path)) {
            return [];
        }

        $content = @file_get_contents($path);
        if ($content === false) {
            return [sprintf('Cannot read %s; please delete it manually.', $path)];
        }
        if (strpos($content, PluginConstants::LEGACY_ENDPOINT_MARKER) === false) {
            // Not ours: leave it alone
            return [];
        }
        if (!@unlink($path)) {
            return [sprintf('Cannot delete %s; please delete it manually.', $path)];
        }

        return [];
    }

    /**
     * Remove the blocks the plugin added to api/.htaccess.
     */
    private function cleanHtaccess(): array
    {
        $path = $this->apiDir . '/.htaccess';
        if (!file_exists($path)) {
            return [];
        }

        $content = @file_get_contents($path);
        if ($content === false) {
            return [sprintf('Cannot read %s; please remove the API Key Wildcard rules manually.', $path)];
        }

        $cleaned = $this->removeWildcardRule($this->removeMultiViews($content));
        if ($cleaned === $content) {
            return [];
        }

        if (!$this->writeAtomic($path, $cleaned)) {
            return [sprintf('Cannot write %s; please remove the API Key Wildcard rules manually.', $path)];
        }

        return [];
    }

    /**
     * Remove the MultiViews block exactly as it was inserted after
     * "RewriteEngine On". An "Options -MultiViews" line without the
     * plugin's comment is not ours and stays.
     */
    public function removeMultiViews(string $content): string
    {
        $pattern = '/\R\R[ \t]*' . preg_quote(PluginConstants::LEGACY_MULTIVIEWS_COMMENT, '/')
            . '[ \t]*\R[ \t]*' . preg_quote(PluginConstants::LEGACY_MULTIVIEWS, '/') . '[ \t]*(?=\R|$)/';

        $result = preg_replace($pattern, '', $content);

        return $result === null ? $content : $result;
    }

    /**
     * Remove the wildcard rewrite rule, its two RewriteCond lines and the
     * comments the plugin or its sample .htaccess put around it.
     */
    public function removeWildcardRule(string $content): string
    {
        $lines = preg_split('/(?<=\n)/', $content);
        $ruleIndex = null;
        foreach ($lines as $i => $line) {
            if (preg_match('/^\s*RewriteRule\s+\^wildcard\/\(\.\*\)\$\s+wildcard\.php\/\$1\s+\[L\]\s*$/', $line)) {
                $ruleIndex = $i;
                break;
            }
        }
        if ($ruleIndex === null) {
            return $content;
        }

        $first = $ruleIndex;
        $last = $ruleIndex;

        // Walk back over the two RewriteCond lines, then over the comments
        $expected = ['!-d', '!-f'];
        for ($i = $ruleIndex - 1; $i >= 0; $i--) {
            $line = trim($lines[$i]);
            if ($line === '') {
                continue;
            }
            if ($expected && $line === 'RewriteCond %{REQUEST_FILENAME} ' . $expected[0]) {
                array_shift($expected);
                $first = $i;
                continue;
            }
            if (!$expected && in_array($line, PluginConstants::LEGACY_WILDCARD_COMMENTS, true)) {
                $first = $i;
                continue;
            }
            break;
        }
        if ($expected) {
            // Not the block the plugin wrote: leave the file alone
            return $content;
        }

        // Walk forward to the "Default API endpoint" comment the plugin added
        for ($i = $ruleIndex + 1; $i < count($lines); $i++) {
            $line = trim($lines[$i]);
            if ($line === '') {
                continue;
            }
            if ($line === PluginConstants::LEGACY_DEFAULT_COMMENT) {
                $last = $i;
            }
            break;
        }

        array_splice($lines, $first, $last - $first + 1);

        return implode('', $lines);
    }

    /**
     * Write through a temporary file in the same directory and rename it,
     * so a failed write never leaves a truncated .htaccess behind.
     */
    private function writeAtomic(string $path, string $content): bool
    {
        $mode = @fileperms($path);
        $tmp = @tempnam(dirname($path), '.htaccess.');
        if ($tmp !== false && dirname($tmp) !== dirname($path)) {
            // tempnam() fell back to the system temp dir: no atomic rename possible
            @unlink($tmp);
            $tmp = false;
        }

        if ($tmp !== false && @file_put_contents($tmp, $content) === strlen($content)) {
            if ($mode !== false) {
                @chmod($tmp, $mode & 0777);
            }
            if (@rename($tmp, $path)) {
                return true;
            }
        }
        if ($tmp !== false && file_exists($tmp)) {
            @unlink($tmp);
        }

        // Directory not writable: fall back to writing the file in place
        return @file_put_contents($path, $content, LOCK_EX) === strlen($content);
    }
}
