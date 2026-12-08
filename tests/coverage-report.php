<?php
/**
 * Summarize Xdebug line, branch-edge and path coverage for package source files.
 * The percentages are limited to source files observed by Xdebug.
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
$branchCombined = array();
$pathCombined = array();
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
    foreach ($coverage as $path => $fileCoverage) {
        $realPath = realpath($path);
        if ($realPath === false || strpos($realPath, $sourcePrefix) !== 0 || !is_array($fileCoverage)) {
            continue;
        }
        if (isset($fileCoverage['lines']) && is_array($fileCoverage['lines'])) {
            $lines = $fileCoverage['lines'];
            $functions = isset($fileCoverage['functions']) && is_array($fileCoverage['functions'])
                ? $fileCoverage['functions']
                : array();
        } else {
            // Keep compatibility with Xdebug's line-only shape for script files.
            $lines = $fileCoverage;
            $functions = array();
        }
        if (!isset($combined[$realPath])) {
            $combined[$realPath] = array();
        }
        foreach ($lines as $line => $status) {
            if (!is_numeric($line) || !is_numeric($status)) {
                continue;
            }
            $line = (int) $line;
            if (!isset($combined[$realPath][$line]) || (int) $status > 0) {
                $combined[$realPath][$line] = (int) $status;
            }
        }
        foreach ($functions as $functionName => $functionCoverage) {
            if (!is_array($functionCoverage)) {
                continue;
            }
            $branches = isset($functionCoverage['branches']) && is_array($functionCoverage['branches'])
                ? $functionCoverage['branches']
                : array();
            foreach ($branches as $branchId => $branch) {
                if (!is_array($branch) || !isset($branch['out']) || !is_array($branch['out'])) {
                    continue;
                }
                $branchKey = $realPath . "\0" . $functionName . "\0" . $branchId;
                if (!isset($branchCombined[$branchKey])) {
                    $branchCombined[$branchKey] = array(
                        'out' => $branch['out'],
                        'hits' => array(),
                        'line_start' => isset($branch['line_start']) ? $branch['line_start'] : null,
                        'line_end' => isset($branch['line_end']) ? $branch['line_end'] : null,
                        'op_start' => isset($branch['op_start']) ? $branch['op_start'] : null,
                        'op_end' => isset($branch['op_end']) ? $branch['op_end'] : null
                    );
                }
                foreach ($branch['out'] as $edgeIndex => $target) {
                    if (!array_key_exists($edgeIndex, $branchCombined[$branchKey]['hits'])) {
                        $branchCombined[$branchKey]['hits'][$edgeIndex] = false;
                    }
                    if (isset($branch['out_hit'][$edgeIndex]) && (int) $branch['out_hit'][$edgeIndex] > 0) {
                        $branchCombined[$branchKey]['hits'][$edgeIndex] = true;
                    }
                }
            }
            $paths = isset($functionCoverage['paths']) && is_array($functionCoverage['paths'])
                ? $functionCoverage['paths']
                : array();
            foreach ($paths as $pathId => $pathData) {
                if (!is_array($pathData) || !isset($pathData['path']) || !is_array($pathData['path'])) {
                    continue;
                }
                $pathKey = $realPath . "\0" . $functionName . "\0" . $pathId;
                if (!isset($pathCombined[$pathKey])) {
                    $pathCombined[$pathKey] = array('path' => $pathData['path'], 'hit' => false);
                }
                if (isset($pathData['hit']) && (int) $pathData['hit'] > 0) {
                    $pathCombined[$pathKey]['hit'] = true;
                }
            }
        }
    }
}
ksort($combined);
$observedLines = 0;
$coveredLines = 0;
$uncoveredLines = array();
echo "Xdebug line coverage (observed source files only)\n";
echo "=================================================\n";
foreach ($combined as $path => $lines) {
    ksort($lines);
    $fileLines = 0;
    $fileCovered = 0;
    foreach ($lines as $lineNumber => $status) {
        // Xdebug marks non-executable lines as -1 and dead code as -2.
        // Neither belongs in the executable-line denominator.
        if ((int) $status === -1 || (int) $status === -2) {
            continue;
        }
        $fileLines++;
        if ((int) $status > 0) {
            $fileCovered++;
        } elseif ((int) $status === 0) {
            $uncoveredLines[$path][] = (int) $lineNumber;
        }
    }
    $observedLines += $fileLines;
    $coveredLines += $fileCovered;
    $relative = substr($path, strlen($sourcePrefix));
    $percent = $fileLines === 0 ? 0 : ($fileCovered / $fileLines) * 100;
    printf("%6.2f%%  %4d/%-4d  %s\n", $percent, $fileCovered, $fileLines, $relative);
    if (!empty($uncoveredLines[$path])) {
        sort($uncoveredLines[$path]);
        echo "           uncovered lines: " . implode(", ", $uncoveredLines[$path]) . "\n";
    }
}
$unobserved = array_values(array_diff($sourceFiles, array_keys($combined)));
sort($unobserved);
$overall = $observedLines === 0 ? 0 : ($coveredLines / $observedLines) * 100;
$branchTotal = 0;
$branchCovered = 0;
$decisionTotal = 0;
$decisionCovered = 0;
$nonDecisionEdges = 0;
foreach ($branchCombined as $branch) {
    $isDecision = count($branch['out']) >= 2;
    if (!$isDecision) {
        $nonDecisionEdges += count($branch['out']);
    }
    foreach ($branch['out'] as $edgeIndex => $target) {
        $branchTotal++;
        if ($isDecision) {
            $decisionTotal++;
        }
        if (!empty($branch['hits'][$edgeIndex])) {
            $branchCovered++;
            if ($isDecision) {
                $decisionCovered++;
            }
        }
    }
}
$pathTotal = count($pathCombined);
$pathCovered = 0;
foreach ($pathCombined as $pathData) {
    if ($pathData['hit']) {
        $pathCovered++;
    }
}
echo "-------------------------------------------------\n";
printf("Observed line coverage: %.2f%% (%d/%d executable lines)\n", $overall, $coveredLines, $observedLines);
printf("Source files observed: %d/%d\n", count($combined), count($sourceFiles));
if ($unobserved) {
    echo "Not loaded by any runner (not included in percentage):\n";
    foreach ($unobserved as $path) {
        echo "  - " . substr($path, strlen($sourcePrefix)) . "\n";
    }
}
if ($branchTotal === 0 || $pathTotal === 0) {
    fwrite(STDERR, "Xdebug did not provide branch and path data for the source files.\n");
    exit(2);
}
printf("Branch-edge coverage (all Xdebug edges): %.2f%% (%d/%d edges)\n", ($branchCovered / $branchTotal) * 100, $branchCovered, $branchTotal);
printf("Multi-exit branch-edge coverage (heuristic; 2+ outgoing edges): %.2f%% (%d/%d edges)\n", $decisionTotal === 0 ? 100 : ($decisionCovered / $decisionTotal) * 100, $decisionCovered, $decisionTotal);
printf("Single-exit edges excluded from multi-exit metric: %d\n", $nonDecisionEdges);
if ($decisionCovered < $decisionTotal) {
    echo "Uncovered multi-exit branch edges:\n";
    foreach ($branchCombined as $branchKey => $branch) {
        if (count($branch['out']) < 2) {
            continue;
        }
        list($path, $functionName, $branchId) = explode("\0", $branchKey);
        foreach ($branch['out'] as $edgeIndex => $target) {
            if (empty($branch['hits'][$edgeIndex])) {
                printf("  %s:%s-%s (ops %s-%s) :: %s branch %s edge %s -> %s\n", substr($path, strlen($sourcePrefix)), $branch["line_start"], $branch["line_end"], $branch["op_start"], $branch["op_end"], $functionName, $branchId, $edgeIndex, (string) $target);
            }
        }
    }
}
printf("Path coverage: %.2f%% (%d/%d paths)\n", ($pathCovered / $pathTotal) * 100, $pathCovered, $pathTotal);
if ($pathCovered < $pathTotal) {
    echo "Uncovered paths:\n";
    foreach ($pathCombined as $pathKey => $pathData) {
        if (!$pathData['hit']) {
            list($path, $functionName, $pathId) = explode("\0", $pathKey);
            printf("  %s :: %s path %s: %s\n", substr($path, strlen($sourcePrefix)), $functionName, $pathId, implode(" -> ", $pathData['path']));
        }
    }
}
