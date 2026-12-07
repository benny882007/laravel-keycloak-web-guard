<?php
/**
 * Summarize Xdebug line coverage snapshots for package source files.
 * The percentage is limited to source files observed by Xdebug.
 */
$directory = isset($argv[1]) ? $argv[1] : '';
if ($directory === '' || !is_dir($directory)) {
    fwrite(STDERR, "Usage: php tests/coverage-report.php <snapshot-directory>\n");
    exit(2);
}
$sourceRoot = realpath(dirname(__DIR__) . '/src');
if ($sourceRoot === false) {
    fwrite(STDERR, "Unable to locate src/.\n");
    exit(2);
}
$sourcePrefix = $sourceRoot . DIRECTORY_SEPARATOR;
$sourceFiles = array();
$iterator = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($sourceRoot, FilesystemIterator::SKIP_DOTS)
);
foreach ($iterator as $file) {
    if ($file->isFile() && substr($file->getFilename(), -4) === '.php') {
        $sourceFiles[] = realpath($file->getPathname());
    }
}
$combined = array();
$snapshots = glob(rtrim($directory, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . '*.ser');
if (!$snapshots) {
    fwrite(STDERR, "No coverage snapshots were produced.\n");
    exit(2);
}
foreach ($snapshots as $snapshot) {
    $raw = file_get_contents($snapshot);
    $coverage = $raw === false ? false : unserialize($raw, array('allowed_classes' => false));
    if (!is_array($coverage)) {
        fwrite(STDERR, "Invalid coverage snapshot: " . $snapshot . "\n");
        exit(2);
    }
    foreach ($coverage as $path => $lines) {
        $realPath = realpath($path);
        if ($realPath === false || strpos($realPath, $sourcePrefix) !== 0 || !is_array($lines)) {
            continue;
        }
        if (!isset($combined[$realPath])) {
            $combined[$realPath] = array();
        }
        foreach ($lines as $line => $status) {
            $line = (int) $line;
            if (!isset($combined[$realPath][$line]) || (int) $status > 0) {
                $combined[$realPath][$line] = (int) $status;
            }
        }
    }
}
ksort($combined);
$observedLines = 0;
$coveredLines = 0;
echo "Xdebug line coverage (observed source files only)\n";
echo "=================================================\n";
foreach ($combined as $path => $lines) {
    ksort($lines);
    $fileLines = 0;
    $fileCovered = 0;
    foreach ($lines as $status) {
        // Xdebug marks dead code as -2. Executed and executable-but-uncovered
        // lines are included in the denominator.
        if ((int) $status === -2) {
            continue;
        }
        $fileLines++;
        if ((int) $status > 0) {
            $fileCovered++;
        }
    }
    $observedLines += $fileLines;
    $coveredLines += $fileCovered;
    $relative = substr($path, strlen($sourcePrefix));
    $percent = $fileLines === 0 ? 0 : ($fileCovered / $fileLines) * 100;
    printf("%6.2f%%  %4d/%-4d  %s\n", $percent, $fileCovered, $fileLines, $relative);
}
$unobserved = array_values(array_diff($sourceFiles, array_keys($combined)));
sort($unobserved);
$overall = $observedLines === 0 ? 0 : ($coveredLines / $observedLines) * 100;
echo "-------------------------------------------------\n";
printf("Observed line coverage: %.2f%% (%d/%d executable lines)\n", $overall, $coveredLines, $observedLines);
printf("Source files observed: %d/%d\n", count($combined), count($sourceFiles));
if ($unobserved) {
    echo "Not loaded by any runner (not included in percentage):\n";
    foreach ($unobserved as $path) {
        echo "  - " . substr($path, strlen($sourcePrefix)) . "\n";
    }
}
echo "Branch coverage: not measured by this report.\n";
