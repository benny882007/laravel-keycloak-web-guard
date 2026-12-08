<?php

/**
 * Shared strict assertions for the dependency-free regression runners.
 * Keep this file compatible with PHP 7.4.
 */
final class TestAssertions
{
    public static function same($expected, $actual, string $message = ''): void
    {
        if ($expected !== $actual) {
            throw new RuntimeException($message ?: 'Expected ' . var_export($expected, true) . ', got ' . var_export($actual, true));
        }
    }
}
