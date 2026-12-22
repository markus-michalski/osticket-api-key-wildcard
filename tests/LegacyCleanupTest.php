<?php
require __DIR__ . '/bootstrap.php';
require __DIR__ . '/../class.PluginConstants.php';
require __DIR__ . '/../class.LegacyCleanup.php';

// osTicket 1.18 api/.htaccess
$core = <<<'HTACCESS'
<IfModule mod_rewrite.c>

RewriteEngine On

RewriteCond %{REQUEST_FILENAME} !-f
RewriteCond %{REQUEST_FILENAME} !-d
RewriteCond %{REQUEST_URI} (.*/api)

RewriteRule ^(.*)$ %1/http.php/$1 [L]

</IfModule>

HTACCESS;

$multiViews = "RewriteEngine On\n\n  # Disable MultiViews for wildcard endpoint (prevents mod_negotiation)\n  Options -MultiViews";
// What 2.0.x wrote: only the MultiViews block
$withMultiViews = str_replace('RewriteEngine On', $multiViews, $core);
// What 1.x wrote: MultiViews block and rewrite rule
$rule = "# Wildcard API endpoint (must come BEFORE the default rule)\n"
    . "RewriteCond %{REQUEST_FILENAME} !-f\n"
    . "RewriteCond %{REQUEST_FILENAME} !-d\n"
    . "RewriteRule ^wildcard/(.*)$ wildcard.php/\$1 [L]\n\n"
    . "# Default API endpoint (standard osTicket)\n";
$anchor = 'RewriteCond %{REQUEST_FILENAME} !-f';
$withRule = str_replace($anchor, $rule . $anchor, $withMultiViews);
// The same rule as the 1.x code really inserted it, with blank lines between
$spaced = str_replace("\n", "\n\n", rtrim($rule, "\n"));
$spaced = str_replace("\n\n\n\n# Default", "\n\n\n# Default", $spaced) . "\n\n";
$withSpacedRule = str_replace($anchor, $spaced . $anchor, $withMultiViews);
$endpoint = "<?php\n// Part of: API Key Wildcard Plugin\n";

function apiDir($htaccess, $endpoint = null)
{
    $dir = tmpdir();
    file_put_contents("$dir/.htaccess", $htaccess);
    if ($endpoint !== null) {
        file_put_contents("$dir/wildcard.php", $endpoint);
    }

    return $dir;
}

function cleanup($dir)
{
    return (new LegacyCleanup($dir))->run();
}

$variants = ['MultiViews block' => $withMultiViews, 'both blocks' => $withRule, 'spaced blocks' => $withSpacedRule];
foreach ($variants as $name => $patched) {
    foreach (['LF' => "\n", 'CRLF' => "\r\n"] as $eol => $break) {
        $dir = apiDir(str_replace("\n", $break, $patched), $endpoint);
        check(cleanup($dir) === [], "$name, $eol: no errors");
        check(file_get_contents("$dir/.htaccess") === str_replace("\n", $break, $core), "$name, $eol: core file restored");
        check(!file_exists("$dir/wildcard.php"), "$name, $eol: endpoint removed");
        check(cleanup($dir) === [], "$name, $eol: second run is a no-op");
    }
}

$dir = apiDir($withRule . $rule . "RewriteRule ^x$ y\n", $endpoint);
cleanup($dir);
check(strpos(file_get_contents("$dir/.htaccess"), 'wildcard.php') === false, 'duplicated rule block removed');

$sample = "RewriteEngine On\n\n  # Enable PATH_INFO for wildcard.php\n"
    . "  # This is needed so Apache accepts URLs like wildcard.php/tickets.json\n  AcceptPathInfo On\n\n"
    . "  " . str_replace("\n", "\n  ", $rule) . "\n  RewriteRule ^(.*)$ %1/http.php/$1 [L]\n";
$dir = apiDir($sample);
check(cleanup($dir) === [], 'sample file: no errors');
$out = file_get_contents("$dir/.htaccess");
check(stripos($out, 'wildcard') === false && strpos($out, 'AcceptPathInfo') === false, 'sample file: all plugin lines removed');
check(strpos($out, 'http.php') !== false, 'sample file: default rule kept');

$own = "RewriteEngine On\nOptions -MultiViews\nAcceptPathInfo On\n";
$dir = apiDir($own, "<?php // unrelated\n");
check(cleanup($dir) === [] && file_get_contents("$dir/.htaccess") === $own, 'foreign directives kept');
check(file_exists("$dir/wildcard.php"), 'foreign wildcard.php kept');

$custom = "RewriteEngine On\nRewriteRule ^wildcard/(.*)$ wildcard.php/\$1 [L,QSA]\n";
$dir = apiDir($custom, $endpoint);
check(count(cleanup($dir)) === 1, 'changed rule is reported');
check(file_get_contents("$dir/.htaccess") === $custom, 'changed rule is not edited');

check(cleanup(tmpdir()) === [], 'nothing present: no errors');

$dir = apiDir($withRule);
chmod("$dir/.htaccess", 0640);
cleanup($dir);
clearstatcache();
check((fileperms("$dir/.htaccess") & 0777) === 0640, 'file mode kept');

$dir = apiDir('');
unlink("$dir/.htaccess");
$shared = tmpdir() . '/shared.htaccess';
file_put_contents($shared, $withRule);
symlink($shared, "$dir/.htaccess");
cleanup($dir);
check(is_link("$dir/.htaccess") && file_get_contents($shared) === $core, 'symlink kept, target cleaned');

// Permission cases cannot be produced as root
if (function_exists('posix_getuid') && posix_getuid() !== 0) {
    $dir = apiDir($withRule, $endpoint);
    chmod($dir, 0555);
    check(count(cleanup($dir)) === 1, 'read-only directory: endpoint reported');
    check(file_get_contents("$dir/.htaccess") === $core, 'read-only directory: htaccess written in place');
    chmod($dir, 0755);

    $dir = apiDir($withRule);
    chmod("$dir/.htaccess", 0200);
    check(count(cleanup($dir)) === 1, 'unreadable htaccess reported');
    chmod("$dir/.htaccess", 0644);
    check(file_get_contents("$dir/.htaccess") === $withRule, 'unreadable htaccess not overwritten');
}

finish();
