<?php

declare(strict_types=1);

namespace Parisek\LintKit\Tests\Support;

/**
 * Runs PHPStan with one config of tests/config and groups the messages by file.
 */
final class PhpStanLint
{
    /**
     * @return array<string, list<array{identifier: string, message: string}>> keyed by the real path of the file
     */
    public static function run(string $config): array
    {
        $root = \dirname(__DIR__, 2);
        $command = [
            \PHP_BINARY,
            $root . '/vendor/bin/phpstan',
            'analyse',
            '--configuration=' . $root . '/tests/config/' . $config,
            '--error-format=json',
            '--no-progress',
            '--memory-limit=1G',
        ];

        // PHPStan writes notes to stderr. A file keeps them apart from the report and cannot fill a pipe.
        $log = tmpfile();
        if (false === $log) {
            throw new \RuntimeException('Could not create a temporary file.');
        }
        $process = proc_open($command, [1 => ['pipe', 'w'], 2 => $log], $pipes, $root);
        if (!\is_resource($process)) {
            throw new \RuntimeException('Could not start phpstan.');
        }
        $stdout = (string) stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        $exit = proc_close($process);

        // PHPStan exits with 1 when it finds something. A crash or a broken config gives no JSON, or a
        // general error. Neither must read as "0 findings".
        $report = json_decode($stdout, true);
        if (!\is_array($report) || !\is_array($report['files'] ?? null) || [] !== ($report['errors'] ?? null)) {
            rewind($log);
            throw new \RuntimeException(\sprintf("phpstan did not produce a clean report (exit %d):\n%s\n%s", $exit, substr($stdout, 0, 2000), substr((string) stream_get_contents($log), 0, 2000)));
        }

        $found = [];
        foreach ($report['files'] as $file => $result) {
            $path = realpath((string) $file);
            foreach ($result['messages'] as $message) {
                $found[false === $path ? (string) $file : $path][] = [
                    'identifier' => (string) ($message['identifier'] ?? ''),
                    'message' => (string) $message['message'],
                ];
            }
        }

        return $found;
    }

    /**
     * Parses the `Expected:` line of a PHP fixture.
     *
     *     Expected: 4 errors (portadesign.wp.functionPrefix)
     *
     * @return array{errors: int, identifier: string}|null
     */
    public static function expectation(string $source): ?array
    {
        if (1 !== preg_match('/Expected:\s*(\d+)\s+errors?\s*\(([^)]+)\)/', $source, $match)) {
            return null;
        }

        return ['errors' => (int) $match[1], 'identifier' => trim($match[2])];
    }
}
