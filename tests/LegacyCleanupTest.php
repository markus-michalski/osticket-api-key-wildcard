<?php

require_once __DIR__ . '/../class.PluginConstants.php';
require_once __DIR__ . '/../class.LegacyCleanup.php';

/**
 * Removal of what versions up to 2.0.1 left in osTicket's api/ directory
 * (#2), against a copy of the core api/.htaccess.
 */
class LegacyCleanupTest extends PluginTestCase
{
    /** osTicket 1.18 api/.htaccess */
    private const CORE = <<<'HTACCESS'
<IfModule mod_rewrite.c>

RewriteEngine On

RewriteCond %{REQUEST_FILENAME} !-f
RewriteCond %{REQUEST_FILENAME} !-d
RewriteCond %{REQUEST_URI} (.*/api)

RewriteRule ^(.*)$ %1/http.php/$1 [L]

</IfModule>

HTACCESS;

    private const RULE = "# Wildcard API endpoint (must come BEFORE the default rule)\n"
        . "RewriteCond %{REQUEST_FILENAME} !-f\n"
        . "RewriteCond %{REQUEST_FILENAME} !-d\n"
        . "RewriteRule ^wildcard/(.*)$ wildcard.php/\$1 [L]\n\n"
        . "# Default API endpoint (standard osTicket)\n";

    private const ANCHOR = 'RewriteCond %{REQUEST_FILENAME} !-f';

    private const ENDPOINT = "<?php\n// Part of: API Key Wildcard Plugin\n";

    /** What 2.0.x wrote: only the MultiViews block */
    private static function withMultiViews(): string
    {
        $multiViews = "RewriteEngine On\n\n  # Disable MultiViews for wildcard endpoint (prevents mod_negotiation)\n  Options -MultiViews";

        return str_replace('RewriteEngine On', $multiViews, self::CORE);
    }

    /** What 1.x wrote: MultiViews block and rewrite rule */
    private static function withRule(): string
    {
        return str_replace(self::ANCHOR, self::RULE . self::ANCHOR, self::withMultiViews());
    }

    /** The same rule as the 1.x code really inserted it, with blank lines between */
    private static function withSpacedRule(): string
    {
        $spaced = str_replace("\n", "\n\n", rtrim(self::RULE, "\n"));
        $spaced = str_replace("\n\n\n\n# Default", "\n\n\n# Default", $spaced) . "\n\n";

        return str_replace(self::ANCHOR, $spaced . self::ANCHOR, self::withMultiViews());
    }

    private function apiDir(string $htaccess, ?string $endpoint = null): string
    {
        $dir = $this->tmpdir();
        file_put_contents("$dir/.htaccess", $htaccess);
        if ($endpoint !== null) {
            file_put_contents("$dir/wildcard.php", $endpoint);
        }

        return $dir;
    }

    /** @return string[] */
    private static function cleanup(string $dir): array
    {
        return (new LegacyCleanup($dir))->run();
    }

    /** @return array<string, array{string, string}> */
    public function patchedFiles(): array
    {
        $cases = [];
        $variants = ['MultiViews block' => self::withMultiViews(), 'both blocks' => self::withRule(), 'spaced blocks' => self::withSpacedRule()];
        foreach ($variants as $name => $patched) {
            foreach (['LF' => "\n", 'CRLF' => "\r\n"] as $eol => $break) {
                $cases["$name, $eol"] = [str_replace("\n", $break, $patched), str_replace("\n", $break, self::CORE)];
            }
        }

        return $cases;
    }

    /**
     * @dataProvider patchedFiles
     */
    public function testPluginBlocksAreRemoved(string $patched, string $core): void
    {
        $dir = $this->apiDir($patched, self::ENDPOINT);
        $this->assertSame([], self::cleanup($dir), 'no errors');
        $this->assertSame($core, file_get_contents("$dir/.htaccess"), 'core file restored');
        $this->assertFileDoesNotExist("$dir/wildcard.php", 'endpoint removed');
        $this->assertSame([], self::cleanup($dir), 'second run is a no-op');
    }

    public function testDuplicatedRuleBlockIsRemoved(): void
    {
        $dir = $this->apiDir(self::withRule() . self::RULE . "RewriteRule ^x$ y\n", self::ENDPOINT);
        self::cleanup($dir);
        $this->assertStringNotContainsString('wildcard.php', (string) file_get_contents("$dir/.htaccess"));
    }

    public function testSampleFile(): void
    {
        $sample = "RewriteEngine On\n\n  # Enable PATH_INFO for wildcard.php\n"
            . "  # This is needed so Apache accepts URLs like wildcard.php/tickets.json\n  AcceptPathInfo On\n\n"
            . "  " . str_replace("\n", "\n  ", self::RULE) . "\n  RewriteRule ^(.*)$ %1/http.php/$1 [L]\n";
        $dir = $this->apiDir($sample);
        $this->assertSame([], self::cleanup($dir), 'no errors');
        $out = (string) file_get_contents("$dir/.htaccess");
        $this->assertStringNotContainsStringIgnoringCase('wildcard', $out, 'all plugin lines removed');
        $this->assertStringNotContainsString('AcceptPathInfo', $out, 'all plugin lines removed');
        $this->assertStringContainsString('http.php', $out, 'default rule kept');
    }

    public function testForeignContentIsKept(): void
    {
        $own = "RewriteEngine On\nOptions -MultiViews\nAcceptPathInfo On\n";
        $dir = $this->apiDir($own, "<?php // unrelated\n");
        $this->assertSame([], self::cleanup($dir));
        $this->assertSame($own, file_get_contents("$dir/.htaccess"), 'foreign directives kept');
        $this->assertFileExists("$dir/wildcard.php", 'foreign wildcard.php kept');
    }

    public function testChangedRuleIsReportedNotEdited(): void
    {
        $custom = "RewriteEngine On\nRewriteRule ^wildcard/(.*)$ wildcard.php/\$1 [L,QSA]\n";
        $dir = $this->apiDir($custom, self::ENDPOINT);
        $this->assertCount(1, self::cleanup($dir), 'changed rule is reported');
        $this->assertSame($custom, file_get_contents("$dir/.htaccess"), 'changed rule is not edited');
    }

    public function testNothingPresent(): void
    {
        $this->assertSame([], self::cleanup($this->tmpdir()));
    }

    public function testFileModeIsKept(): void
    {
        $dir = $this->apiDir(self::withRule());
        chmod("$dir/.htaccess", 0640);
        self::cleanup($dir);
        clearstatcache();
        $this->assertSame(0640, fileperms("$dir/.htaccess") & 0777);
    }

    public function testSymlinkIsKeptAndTargetCleaned(): void
    {
        $dir = $this->tmpdir();
        $shared = $this->tmpdir() . '/shared.htaccess';
        file_put_contents($shared, self::withRule());
        symlink($shared, "$dir/.htaccess");
        self::cleanup($dir);
        $this->assertTrue(is_link("$dir/.htaccess"), 'symlink kept');
        $this->assertSame(self::CORE, file_get_contents($shared), 'target cleaned');
    }

    public function testReadOnlyDirectory(): void
    {
        $this->skipAsRoot();
        $dir = $this->apiDir(self::withRule(), self::ENDPOINT);
        chmod($dir, 0555);
        $errors = self::cleanup($dir);
        chmod($dir, 0755);
        $this->assertCount(1, $errors, 'endpoint reported');
        $this->assertSame(self::CORE, file_get_contents("$dir/.htaccess"), 'htaccess written in place');
    }

    public function testUnreadableHtaccess(): void
    {
        $this->skipAsRoot();
        $dir = $this->apiDir(self::withRule());
        chmod("$dir/.htaccess", 0200);
        $errors = self::cleanup($dir);
        chmod("$dir/.htaccess", 0644);
        $this->assertCount(1, $errors, 'unreadable htaccess reported');
        $this->assertSame(self::withRule(), file_get_contents("$dir/.htaccess"), 'not overwritten');
    }

    private function skipAsRoot(): void
    {
        if (!function_exists('posix_getuid') || posix_getuid() === 0) {
            $this->markTestSkipped('Permission cases cannot be produced as root');
        }
    }
}
