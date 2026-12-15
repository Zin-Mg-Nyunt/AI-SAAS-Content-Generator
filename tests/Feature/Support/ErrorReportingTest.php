<?php

use App\Domain\Admin\Models\ErrorLog;
use App\Domain\Providers\Data\ProviderResult;
use App\Domain\Providers\Enums\ErrorClass;
use App\Domain\Providers\Models\AiProviderModel;
use App\Domain\Providers\ProviderHealthService;
use App\Domain\Support\ErrorReporter;
use App\Domain\Support\ErrorSanitizer;
use App\Domain\Support\Jobs\SendCriticalAlert;
use App\Mail\CriticalErrorAlert;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Symfony\Component\Mailer\Exception\TransportException;

beforeEach(function () {
    Queue::fake();
    $this->admin = User::factory()->superAdmin()->create();
});

function boom(string $message = 'Something broke'): void
{
    report(new RuntimeException($message));
}

test('warnings and above are recorded with their level; lower levels are not', function () {
    Log::debug('d');
    Log::info('i');
    Log::notice('n');
    Log::warning('w');
    Log::error('e');
    Log::critical('c');
    Log::emergency('x');

    expect(ErrorLog::query()->orderBy('id')->pluck('level', 'message')->all())
        ->toBe(['w' => 'warning', 'e' => 'error', 'c' => 'critical', 'x' => 'critical']);
});

test('repeats share one row even when ids and numbers differ', function () {
    $this->travelTo(now()->startOfSecond());
    boom('Order 12 failed for someone@example.com');
    $this->travel(5)->minutes();
    boom('Order 990 failed for other@example.com');

    $error = ErrorLog::query()->sole();
    expect($error->count)->toBe(2)
        ->and($error->message)->toBe('RuntimeException: Order N failed for [email]')
        ->and((int) $error->first_seen->diffInMinutes($error->last_seen))->toBe(5);
});

test('the same message from another exception class is another row', function () {
    report(new RuntimeException('x'));
    report(new LogicException('x'));

    expect(ErrorLog::query()->count())->toBe(2);
});

test('user text, keys and SQL values never reach the record', function () {
    $secret = 'my private prompt about chocolate';
    $key = 'AIzaSyFakeFakeFake1234567890';

    boom("Undefined array key \"{$secret}\"");
    report(new QueryException('mysql', 'insert into contents (body) values (?)', [$secret], new PDOException("Data too long: {$secret}")));
    Log::error('Call failed', ['prompt' => $secret, 'api_key' => $key, 'reason' => $secret, 'payment_id' => 7, 'http_status' => 500]);
    boom("Rejected key {$key}");

    $stored = json_encode(ErrorLog::query()->get());
    expect($stored)->not->toContain('chocolate')->not->toContain($key);
    expect(ErrorLog::query()->where('message', 'Call failed')->sole()->context)->toMatchArray(['payment_id' => 7, 'http_status' => 500])
        ->not->toHaveKeys(['prompt', 'api_key', 'reason']);
});

test('an unreadable message is still recorded', function () {
    boom("bad \xB1\x31 bytes");

    expect(ErrorLog::query()->count())->toBe(1);
});

test('a rollback does not undo the record', function () {
    try {
        DB::transaction(function (): void {
            Log::error('Inside a transaction');

            throw new RuntimeException('roll back');
        });
    } catch (RuntimeException) {
    }

    expect(ErrorLog::query()->where('message', 'Inside a transaction')->sole()->count)->toBe(1);
});

test('a record made in a transaction that commits is written once', function () {
    DB::transaction(fn () => Log::error('Inside a transaction'));

    expect(ErrorLog::query()->sole()->count)->toBe(1);
});

test('a failure while recording stays quiet and does not loop', function () {
    $this->mock(ErrorSanitizer::class)->shouldReceive('mask')->once()->andThrow(new RuntimeException('broken'));
    app()->forgetInstance(ErrorReporter::class);

    Log::error('original');

    expect(ErrorLog::query()->count())->toBe(0);
});

test('PHP deprecations are left to their own log', function () {
    event(new MessageLogged('warning', 'Foo is deprecated in /app/vendor/x.php on line 12'));

    expect(ErrorLog::query()->count())->toBe(0);
});

test('the route pattern is kept, not the address with its token', function () {
    Route::get('/boom/{token}', fn () => throw new RuntimeException('x'));

    $this->get('/boom/secret-token-value')->assertServerError();

    expect(ErrorLog::query()->sole()->context['route'])->toBe('GET /boom/{token}');
});

test('only critical errors email, and only active superadmins', function () {
    User::factory()->create();
    Log::warning('w');
    Log::error('e');
    Queue::assertNothingPushed();

    Log::critical('c');

    Queue::assertPushed(SendCriticalAlert::class, 1);
    Queue::assertPushed(SendCriticalAlert::class, fn (SendCriticalAlert $job): bool => $job->adminId === $this->admin->id && ! $job->isFollowUp);
});

test('repeats in the cooldown only count; after it one follow-up goes out', function () {
    $this->travelTo(now()->startOfSecond());
    Log::critical('c');
    $this->travel(59)->minutes();
    Log::critical('c');
    Queue::assertPushed(SendCriticalAlert::class, 1);

    $this->travel(1)->minutes();
    Log::critical('c');
    Log::critical('c');

    Queue::assertPushed(SendCriticalAlert::class, 2);
    Queue::assertPushed(SendCriticalAlert::class, fn (SendCriticalAlert $job): bool => $job->isFollowUp);
    expect(ErrorLog::query()->sole()->count)->toBe(4);
});

test('different critical errors each have their own cooldown', function () {
    Log::critical('one');
    Log::critical('two');

    Queue::assertPushed(SendCriticalAlert::class, 2);
});

test('the alert email shows the count and is counted once it is sent', function () {
    Mail::fake();
    Log::critical('Credit ledger mismatch', ['wallets' => [['user_id' => 1]]]);
    Log::critical('Credit ledger mismatch', ['wallets' => [['user_id' => 1]]]);
    $error = ErrorLog::query()->sole();
    expect($error->alerts_sent)->toBe(0);

    (new SendCriticalAlert($error->id, $this->admin->id, 1, true))->handle();

    Mail::assertSent(CriticalErrorAlert::class, fn (CriticalErrorAlert $mail): bool => $mail->hasTo($this->admin->email));
    expect($error->fresh()->alerts_sent)->toBe(1);
    (new CriticalErrorAlert($error, true))->assertSeeInHtml('Credit ledger mismatch')->assertSeeInHtml('still happening')->assertSeeInHtml('1 row(s)');
});

test('an alert that cannot be sent is logged, never alerts again and is not counted', function () {
    Log::critical('c');
    $error = ErrorLog::query()->sole();
    Mail::shouldReceive('to->send')->once()->andThrow(new TransportException('smtp down'));

    (new SendCriticalAlert($error->id, $this->admin->id, 1, false))->handle();

    expect(ErrorLog::query()->where('level', 'critical')->count())->toBe(1)
        ->and(ErrorLog::query()->where('level', 'error')->sole()->message)->toBe('A critical alert email could not be sent')
        ->and($error->fresh()->alerts_sent)->toBe(0);
    Queue::assertPushed(SendCriticalAlert::class, 1);
});

test('a mail server failure is critical and one group for every email', function () {
    report(new TransportException('Connection to smtp.example.com refused for a@example.com'));
    Log::error('Job failed', ['exception' => new TransportException('timeout')]);

    $error = ErrorLog::query()->sole();
    expect($error->level)->toBe('critical')->and($error->count)->toBe(2)->and($error->message)->not->toContain('example.com');
});

test('five refused webhook signatures in a row are critical', function () {
    config(['services.stripe.webhook_secret' => 'whsec_test']);

    foreach (range(1, 4) as $ignored) {
        $this->postJson('/stripe/webhook', [])->assertStatus(400);
    }
    expect(ErrorLog::query()->sole())->level->toBe('warning')->category->toBe('payment')->count->toBe(4);

    $this->postJson('/stripe/webhook', [])->assertStatus(400);
    expect(ErrorLog::query()->where('level', 'critical')->count())->toBe(1);
});

test('a valid webhook ends the row of refused signatures', function () {
    config(['services.stripe.webhook_secret' => 'whsec_test']);
    $payload = json_encode(['id' => 'evt_1', 'object' => 'event', 'type' => 'other', 'livemode' => false, 'data' => ['object' => ['id' => 'x', 'object' => 'charge']]]);
    $time = time();
    $signature = "t={$time},v1=".hash_hmac('sha256', "{$time}.{$payload}", 'whsec_test');

    foreach (range(1, 4) as $ignored) {
        $this->postJson('/stripe/webhook', []);
    }
    $this->call('POST', '/stripe/webhook', server: ['HTTP_STRIPE_SIGNATURE' => $signature, 'CONTENT_TYPE' => 'application/json'], content: $payload)->assertOk();
    $this->postJson('/stripe/webhook', []);

    expect(ErrorLog::query()->where('level', 'critical')->exists())->toBeFalse();
});

test('critical only when no switched-on model is healthy any more', function () {
    $first = AiProviderModel::factory()->create();
    $second = AiProviderModel::factory()->create();
    $fail = function (AiProviderModel $model): void {
        foreach (range(1, 3) as $ignored) {
            app(ProviderHealthService::class)->recordResult($model, ProviderResult::failed(ErrorClass::Server, 'server', 20, httpStatus: 503));
        }
    };

    $fail($first);
    expect(ErrorLog::query()->exists())->toBeFalse();

    $fail($second);
    expect(ErrorLog::query()->sole())->level->toBe('critical')->category->toBe('provider')->message->toBe('All AI models are unhealthy');
});

test('a model the provider does not know is critical', function () {
    $model = AiProviderModel::factory()->create();

    app(ProviderHealthService::class)->recordResult($model, ProviderResult::failed(ErrorClass::InvalidRequest, 'x', 20, httpStatus: 400));
    expect(ErrorLog::query()->exists())->toBeFalse();

    app(ProviderHealthService::class)->recordResult($model, ProviderResult::failed(ErrorClass::InvalidRequest, 'x', 20, httpStatus: 404));
    expect(ErrorLog::query()->sole()->level)->toBe('critical');
});
