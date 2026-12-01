<?php
declare(strict_types=1);

// Tiny assert-based test harness: test() reports PASS/FAIL, any failure makes the process exit 1.
error_reporting(E_ALL);
set_error_handler(static function (int $no, string $msg, string $file, int $line): bool {
    if (!(error_reporting() & $no)) {
        return false; // respect @-suppressed calls
    }
    throw new ErrorException($msg, 0, $no, $file, $line);
});

$GLOBALS['__test_failures'] = 0;

function test(string $name, callable $fn): void
{
    try {
        $fn();
        echo "PASS {$name}\n";
    } catch (Throwable $e) {
        $GLOBALS['__test_failures']++;
        echo "FAIL {$name}: " . $e->getMessage() . "\n";
    }
}

function eq($expected, $actual): void
{
    if ($expected !== $actual) {
        throw new Exception('expected ' . var_export($expected, true) . ', got ' . var_export($actual, true));
    }
}

register_shutdown_function(static function (): void {
    if ($GLOBALS['__test_failures'] > 0) {
        exit(1);
    }
});
