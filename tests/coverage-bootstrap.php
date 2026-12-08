<?php
/**
 * Xdebug bootstrap used only by the dependency-free regression runners.
 * The shutdown handler writes one isolated line/branch coverage snapshot per process.
 */
if (!function_exists('xdebug_start_code_coverage')) {
    fwrite(STDERR, "Xdebug code coverage is not available.\n");
    exit(2);
}
if (!defined('XDEBUG_CC_BRANCH_CHECK')) {
    fwrite(STDERR, "Xdebug branch coverage is not available.\n");
    exit(2);
}
$output = getenv('COVERAGE_OUTPUT');
if ($output === false || $output === '') {
    fwrite(STDERR, "COVERAGE_OUTPUT must point to a snapshot file.\n");
    exit(2);
}
xdebug_start_code_coverage(XDEBUG_CC_UNUSED | XDEBUG_CC_DEAD_CODE | XDEBUG_CC_BRANCH_CHECK);
register_shutdown_function(function () use ($output) {
    $coverage = xdebug_get_code_coverage();
    if (file_put_contents($output, serialize($coverage), LOCK_EX) === false) {
        fwrite(STDERR, "Unable to write coverage snapshot: " . $output . "\n");
    }
});
