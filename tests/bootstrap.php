<?php
// Minimal test helpers until a test framework is in place (#12)
$failures = 0;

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
    $dir = sys_get_temp_dir() . '/wildcard-test-' . bin2hex(random_bytes(6));
    mkdir($dir);

    return $dir;
}

function finish()
{
    global $failures;
    echo $failures ? "$failures FAILED\n" : "ALL PASSED\n";
    exit($failures ? 1 : 0);
}
