<?php

namespace Tests\Support;

use Closure;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

/**
 * Runs steps at the same moment in separate processes (HLD C9 concurrency tests).
 *
 * Each step runs in a forked child with its own database connection, so row locks, unique
 * indexes and transactions really compete, as they do between two PHP-FPM workers or two queue
 * workers. Data a step needs must be committed first, which is why these tests truncate instead
 * of wrapping each test in a transaction.
 */
final class Concurrently
{
    /**
     * @param  list<Closure(): mixed>  $steps
     * @return list<array{ok: bool, value: mixed, error: ?string}> one result per step, in order
     */
    public static function run(array $steps, int $timeoutSeconds = 30): array
    {
        if (! function_exists('pcntl_fork')) {
            throw new RuntimeException('The pcntl extension is required for the concurrency tests.');
        }

        // A child must never share the parent's socket: closing it there would break the parent.
        DB::disconnect();
        DB::purge();

        $startAt = microtime(true) + 0.3;
        $children = [];

        foreach ($steps as $index => $step) {
            $resultFile = tempnam(sys_get_temp_dir(), 'concurrent-step-');
            $pid = pcntl_fork();

            if ($pid === -1) {
                throw new RuntimeException('Could not fork.');
            }

            if ($pid === 0) {
                self::runChild($step, $resultFile, $startAt);
            }

            $children[$index] = ['pid' => $pid, 'file' => $resultFile];
        }

        $results = [];

        foreach ($children as $index => $child) {
            self::wait($child['pid'], $timeoutSeconds);
            $raw = (string) file_get_contents($child['file']);
            @unlink($child['file']);
            $results[$index] = $raw === ''
                ? ['ok' => false, 'value' => null, 'error' => 'the step ended without a result (killed or crashed)']
                : unserialize($raw);
        }

        ksort($results);

        return array_values($results);
    }

    /** Ends a child step at once, as a killed worker process would end. */
    public static function killCurrentProcess(): never
    {
        posix_kill(getmypid(), SIGKILL);

        exit(1);
    }

    private static function runChild(Closure $step, string $resultFile, float $startAt): never
    {
        DB::purge();
        time_sleep_until($startAt);

        try {
            $result = ['ok' => true, 'value' => $step(), 'error' => null];
        } catch (Throwable $exception) {
            $result = ['ok' => false, 'value' => null, 'error' => $exception::class.': '.$exception->getMessage()];
        }

        file_put_contents($resultFile, serialize($result));

        // SIGKILL skips PHPUnit's shutdown handlers and destructors, which belong to the parent.
        self::killCurrentProcess();
    }

    private static function wait(int $pid, int $timeoutSeconds): void
    {
        $deadline = microtime(true) + $timeoutSeconds;

        while (pcntl_waitpid($pid, $status, WNOHANG) === 0) {
            if (microtime(true) > $deadline) {
                posix_kill($pid, SIGKILL);
                pcntl_waitpid($pid, $status);

                throw new RuntimeException("A concurrent step did not finish within {$timeoutSeconds} seconds.");
            }

            usleep(10_000);
        }
    }
}
