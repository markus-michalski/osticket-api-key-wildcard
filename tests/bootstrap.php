<?php
// Minimal test helpers until a test framework is in place (#12)
$failures = 0;
$tmpdirs = [];

function check($condition, $message)
{
    global $failures;
    echo ($condition ? 'ok   ' : 'FAIL ') . $message . "\n";
    if (!$condition) {
        $failures++;
    }
}

function tmpdir()
{
    global $tmpdirs;
    $dir = sys_get_temp_dir() . '/wildcard-test-' . bin2hex(random_bytes(6));
    mkdir($dir);
    $tmpdirs[] = $dir;

    return $dir;
}

function remove($path)
{
    if (is_dir($path) && !is_link($path)) {
        foreach (array_diff(scandir($path), ['.', '..']) as $entry) {
            remove("$path/$entry");
        }
        rmdir($path);
    } else {
        unlink($path);
    }
}

function finish()
{
    global $failures, $tmpdirs;
    array_map('remove', $tmpdirs);
    echo $failures ? "$failures FAILED\n" : "ALL PASSED\n";
    exit($failures ? 1 : 0);
}
