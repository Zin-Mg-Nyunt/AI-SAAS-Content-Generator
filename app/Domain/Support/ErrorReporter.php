<?php

namespace App\Domain\Support;

use App\Domain\Admin\Models\ErrorLog;
use App\Domain\Support\Events\CriticalErrorRecorded;
use Carbon\CarbonImmutable;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Throwable;

/**
 * Records every Warning, Error and Critical log entry in `error_logs`, one row per fingerprint
 * (HLD C7.5, G-2), next to Laravel's own log file. It listens to the logger, so `Log::…` and
 * `report()` need nothing extra. Alerts are separate: it only announces critical records.
 *
 * It must never break or slow down what is being logged: its own failures go to the log file only,
 * and anything logged while it works is not recorded again.
 */
class ErrorReporter
{
    private const array LEVELS = [
        'warning' => 'warning',
        'error' => 'error',
        'critical' => 'critical',
        'alert' => 'critical',
        'emergency' => 'critical',
    ];

    /** First match on the code's path decides the category; anything else is `app`. */
    private const array CATEGORIES = [
        'payment' => '/Billing|Stripe|Payment|CheckCreditConsistency/',
        'provider' => '/Provider/',
        'generation' => '/Generation|StreamEvents/',
        'auth' => '/Identity|Fortify|Auth|SuperAdmin/',
    ];

    private bool $working = false;

    public function __construct(private ErrorSanitizer $sanitizer) {}

    public function handle(MessageLogged $event): void
    {
        $level = self::LEVELS[$event->level] ?? null;

        if ($this->working || $level === null || $this->isDeprecation($event)) {
            return;
        }

        $this->guarded(function () use ($event, $level): void {
            $record = $this->record($event, $level);
            $saved = false;
            $save = function () use ($record, &$saved): void {
                if (! $saved) {
                    $saved = true;
                    $this->guarded(fn () => $this->save($record));
                }
            };

            // Inside a transaction the row waits for its end: a rollback must not undo it, and its
            // lock must not be held until the commit. Outside one this runs now.
            DB::afterCommit($save);

            if (! $saved) {
                DB::afterRollBack($save);
            }
        });
    }

    /**
     * @return array{level: string, category: string, fingerprint: string, message: string, context: string|null, seen: CarbonImmutable}
     */
    private function record(MessageLogged $event, string $level): array
    {
        $exception = $event->context['exception'] ?? null;
        $exception = $exception instanceof Throwable ? $exception : null;

        if ($exception instanceof TransportExceptionInterface) {
            // The mail server is down: critical (HLD C7.5), one group whichever email hit it first.
            [$level, $location, $category] = ['critical', 'mail', 'app'];
        } else {
            $location = $this->location($exception);
            $category = $this->category($location);
        }

        $message = $exception !== null ? $this->sanitizer->exceptionMessage($exception) : $this->sanitizer->mask($event->message);
        $context = $this->sanitizer->context($event->context);
        $route = request()->route();

        // The route's pattern, not the address: addresses can hold reset and verification tokens.
        if (is_object($route)) {
            $context['route'] = request()->method().' /'.ltrim($route->uri(), '/');
        }

        if ($location !== '' && $location !== 'mail') {
            $context['location'] = $location;
        }

        return [
            'level' => $level,
            'category' => $category,
            'fingerprint' => hash('sha256', implode('|', [$level, $exception !== null ? $exception::class : 'log', $message, $location])),
            'message' => $message,
            'context' => $context === [] ? null : json_encode($context, JSON_THROW_ON_ERROR),
            'seen' => CarbonImmutable::now(),
        ];
    }

    /**
     * @param  array{level: string, category: string, fingerprint: string, message: string, context: string|null, seen: CarbonImmutable}  $record
     */
    private function save(array $record): void
    {
        ['seen' => $seen] = $record;
        unset($record['seen']);

        // One statement, so two workers hitting the same new error never lose a count.
        DB::table('error_logs')->upsert(
            [[...$record, 'first_seen' => $seen, 'last_seen' => $seen, 'count' => 1]],
            ['fingerprint'],
            ['context', 'last_seen', 'count' => DB::raw('`count` + 1')],
        );

        if ($record['level'] === 'critical') {
            event(new CriticalErrorRecorded(ErrorLog::query()->where('fingerprint', $record['fingerprint'])->firstOrFail()));
        }
    }

    /** "app/Domain/Billing/….php:42": where our own code logged or threw; '' when it wasn't ours. */
    private function location(?Throwable $exception): string
    {
        $frames = $exception !== null
            ? [['file' => $exception->getFile(), 'line' => $exception->getLine()], ...$exception->getTrace()]
            : debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 40);

        foreach ($frames as $frame) {
            $file = $frame['file'] ?? '';

            if (str_starts_with($file, app_path()) && $file !== __FILE__) {
                return str_replace('\\', '/', substr($file, strlen(base_path()) + 1)).':'.($frame['line'] ?? 0);
            }
        }

        return '';
    }

    private function category(string $location): string
    {
        foreach (self::CATEGORIES as $category => $pattern) {
            if (preg_match($pattern, $location) === 1) {
                return $category;
            }
        }

        return 'app';
    }

    /** PHP deprecations have their own log channel, but the event doesn't say which one was used. */
    private function isDeprecation(MessageLogged $event): bool
    {
        $exception = $event->context['exception'] ?? null;

        return $event->level === 'warning' && ($exception instanceof \ErrorException
            ? in_array($exception->getSeverity(), [E_DEPRECATED, E_USER_DEPRECATED], true)
            : preg_match('/ in \S+ on line \d+$/', $event->message) === 1);
    }

    private function guarded(callable $work): void
    {
        $before = $this->working;
        $this->working = true;

        try {
            $work();
        } catch (Throwable $failure) {
            // Usually the database is down. The original entry is already in the log file.
            Log::error('An error could not be recorded in error_logs', ['exception' => $failure]);
        } finally {
            $this->working = $before;
        }
    }
}
