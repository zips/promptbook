<?php

declare(strict_types=1);

// A small test runner: php tests/run.php. Each test_* function in the test files is run once.

require dirname(__DIR__) . '/src/bootstrap.php';

final class Failure extends Exception
{
}

function check(bool $condition, string $message = 'check failed'): void
{
    if (!$condition) {
        throw new Failure($message);
    }
}

function same(mixed $expected, mixed $actual, string $message = ''): void
{
    if ($expected !== $actual) {
        throw new Failure(($message !== '' ? "$message\n" : '') . 'expected ' . var_export($expected, true) . "\n     got " . var_export($actual, true));
    }
}

function contains(string $needle, string $haystack, string $message = ''): void
{
    check(str_contains($haystack, $needle), ($message !== '' ? "$message: " : '') . "expected to find " . var_export($needle, true));
}

function throws(string $class, callable $fn, string $needle = ''): void
{
    try {
        $fn();
    } catch (Throwable $error) {
        check($error instanceof $class, "expected $class, got " . get_class($error) . ': ' . $error->getMessage());
        if ($needle !== '') {
            contains($needle, $error->getMessage());
        }
        return;
    }
    throw new Failure("expected $class to be thrown");
}

foreach (glob(__DIR__ . '/*Test.php') as $file) {
    require $file;
}

$tests = array_values(array_filter(get_defined_functions()['user'], fn ($f) => str_starts_with($f, 'test_')));
$failed = 0;
foreach ($tests as $test) {
    try {
        $test();
        echo '.';
    } catch (Throwable $error) {
        $failed++;
        echo "\nFAIL $test: " . $error->getMessage() . ($error instanceof Failure ? '' : "\n" . $error->getTraceAsString()) . "\n";
    }
}
echo "\n" . count($tests) . ' tests, ' . $failed . " failed\n";
exit($failed > 0 ? 1 : 0);
