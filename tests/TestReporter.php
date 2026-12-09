<?php

/**
 * XFAIL requires an exact runner/test identity and a known exception fingerprint fragment.
 * XPASS is review-required and keeps CI non-zero until the registry is updated.
 * PHP 7.4 compatible.
 */
final class TestReporter
{
    private static $counts = ['PASS' => 0, 'XFAIL' => 0, 'XPASS' => 0, 'FAIL' => 0];
    private static $registry;

    private static function registry(): array
    {
        if (self::$registry === null) {
            $json = file_get_contents(__DIR__ . '/ExpectedFailures.json');
            self::$registry = json_decode($json, true);
            if (!is_array(self::$registry)) {
                throw new RuntimeException('Expected-failure registry is missing or invalid JSON');
            }
        }
        return self::$registry;
    }

    private static function runner(): string
    {
        return basename(isset($_SERVER['SCRIPT_FILENAME']) ? $_SERVER['SCRIPT_FILENAME'] : '');
    }

    private static function expected(string $name): ?array
    {
        $registry = self::registry();
        return $registry[self::runner()][$name] ?? null;
    }

    public static function passed(string $name): string
    {
        if (self::expected($name) !== null) {
            self::$counts['XPASS']++;
            echo "XPASS: {$name} — expected defect no longer reproduced; review required\n";
            return 'XPASS';
        }
        self::$counts['PASS']++;
        echo "PASS: {$name}\n";
        return 'PASS';
    }

    public static function failed(string $name, \Throwable $exception): string
    {
        $expected = self::expected($name);
        if ($expected !== null && in_array(get_class($exception), $expected['types'], true)) {
            foreach ($expected['messages'] as $prefix) {
                if (strpos($exception->getMessage(), $prefix) !== false) {
                    self::$counts['XFAIL']++;
                    echo "XFAIL: {$name} — known defect reproduced (" . get_class($exception) . ")\n";
                    return 'XFAIL';
                }
            }
        }
        self::$counts['FAIL']++;
        echo "FAIL: {$name} — " . get_class($exception) . ': ' . $exception->getMessage() . "\n";
        return 'FAIL';
    }

    public static function summary(string $runner, int $passed, int $failed): void
    {
        $accepted = self::$counts['PASS'] + self::$counts['XFAIL'];
        $review = self::$counts['XPASS'] + self::$counts['FAIL'];
        echo "\n{$runner} result: {$accepted} passed, {$review} failed\n";
        echo "{$runner} detail: PASS " . self::$counts['PASS']
            . ", XFAIL " . self::$counts['XFAIL']
            . ", XPASS " . self::$counts['XPASS']
            . ", FAIL " . self::$counts['FAIL'] . "\n";
    }

    public static function exitCode(): int
    {
        return (self::$counts['XPASS'] + self::$counts['FAIL']) === 0 ? 0 : 1;
    }
}
