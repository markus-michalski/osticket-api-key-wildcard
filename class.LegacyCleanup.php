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
     * @return string[] List of errors (empty if nothing failed)
     */
    public function run(): array
    {
        // Rules first, so no rule is left pointing at a deleted file
        $htaccessErrors = $this->cleanHtaccess();

        return array_merge(
            $htaccessErrors,
            $this->removeEndpointFile(),
            $htaccessErrors ? [] : $this->findRemainingRule()
        );
    }

    /**
     * A rewrite rule to wildcard.php that differs from the known blocks is
     * not edited, only reported.
     *
     * @return string[]
     */
    private function findRemainingRule(): array
    {
        $path = $this->apiDir . '/.htaccess';
        $endpoint = $this->apiDir . '/' . PluginConstants::LEGACY_ENDPOINT_FILE;
        if (!file_exists($path) || file_exists($endpoint)) {
            // Nothing to check, or the rule serves a file that is still there
            return [];
        }

        $content = @file_get_contents($path);
        if ($content === false
            || !preg_match('/^[ \t]*RewriteRule[ \t]+\S*wildcard\S*[ \t]+\S*wildcard\.php/m', $content)
        ) {
            return [];
        }

        return [sprintf('Please remove the remaining rewrite rule for wildcard.php from %s manually.', $path)];
    }

    /**
     * Delete api/wildcard.php if it is the copy installed by this plugin.
     *
     * @return string[]
     */
    private function removeEndpointFile(): array
    {
        $path = $this->apiDir . '/' . PluginConstants::LEGACY_ENDPOINT_FILE;
        if (!file_exists($path)) {
            return [];
        }

        $content = @file_get_contents($path);
        if ($content === false) {
            return $this->isGone($path) ? [] : [sprintf('Cannot read %s; please delete it manually.', $path)];
        }
        if (strpos($content, PluginConstants::LEGACY_ENDPOINT_MARKER) === false) {
            // Not ours: leave it alone
            return [];
        }
        if (!@unlink($path) && !$this->isGone($path)) {
            return [sprintf('Cannot delete %s; please delete it manually.', $path)];
        }

        return [];
    }

    /**
     * Whether a parallel request has removed the file in the meantime.
     */
    private function isGone(string $path): bool
    {
        clearstatcache(true, $path);

        return !file_exists($path);
    }

    /**
     * Remove the blocks the plugin added to api/.htaccess.
     *
     * @return string[]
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

        $cleaned = $this->removeMultiViews($content);
        do {
            $previous = $cleaned;
            $cleaned = $this->removeWildcardRule($previous);
        } while ($cleaned !== $previous);
        if ($cleaned !== $content) {
            $cleaned = $this->removeSamplePathInfo($cleaned);
        }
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
        if ($lines === false) {
            return $content;
        }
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
        // Do not leave two blank lines where the block was
        if ($first > 0 && isset($lines[$first])
            && trim($lines[$first - 1]) === '' && trim($lines[$first]) === ''
        ) {
            array_splice($lines, $first, 1);
        }

        return implode('', $lines);
    }

    /**
     * Remove the three PATH_INFO lines of the sample .htaccess that versions
     * up to 2.0.1 had in their repository. Only the exact block is touched.
     */
    private function removeSamplePathInfo(string $content): string
    {
        $lines = [];
        foreach (PluginConstants::LEGACY_SAMPLE_PATH_INFO as $line) {
            $lines[] = '[ \t]*' . preg_quote($line, '/') . '[ \t]*\R';
        }
        $result = preg_replace('/^' . implode('', $lines) . '(?:[ \t]*\R)?/m', '', $content);

        return $result === null ? $content : $result;
    }

    /**
     * Write through a temporary file in the same directory and rename it.
     * If the directory is not writable, the file is written in place, which
     * can truncate it when the disk is full.
     */
    private function writeAtomic(string $path, string $content): bool
    {
        // Keep a symlinked .htaccess a symlink
        $path = realpath($path) ?: $path;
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
