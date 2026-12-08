<?php

/**
 * Consistent output for the dependency-free regression runners.
 * Keep this file compatible with PHP 7.4.
 */
final class TestReporter
{
    public static function passed(string $name): void
    {
        echo "PASS: {$name}\n";
    }

    public static function failed(string $name, \Throwable $exception): void
    {
        echo "FAIL: {$name} — " . get_class($exception) . ': ' . $exception->getMessage() . "\n";
    }

    public static function summary(string $runner, int $passed, int $failed): void
    {
        echo "\n{$runner} result: {$passed} passed, {$failed} failed\n";
    }
}
