<?php

namespace App\Domain\Admin;

use App\Domain\Admin\Models\AdminActivityLog;
use App\Domain\Billing\Enums\CreditTransactionType;
use App\Domain\Billing\Enums\PaymentStatus;
use App\Domain\Billing\Models\CreditTransaction;
use App\Domain\Billing\Models\Payment;
use App\Domain\Generation\Enums\AttemptOutcome;
use App\Domain\Generation\Enums\AttemptPurpose;
use App\Domain\Generation\Enums\GenerationStatus;
use App\Domain\Generation\Models\Generation;
use App\Domain\Generation\Models\GenerationAttempt;
use App\Domain\Identity\Enums\UserStatus;
use App\Domain\Providers\Enums\HealthStatus;
use App\Domain\Providers\Models\AiProviderModel;
use App\Domain\Providers\Models\ProviderLease;
use App\Domain\Support\Enums\ContactMessageStatus;
use App\Domain\Support\Models\ContactMessage;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Admin Dashboard (HLD A7): counts from stored data only; it never calls an AI provider.
 * Revenue sums Paid payments (G-15); credits sold sums granted purchase credits (G-38); active
 * users are accounts that aren't suspended (G-14). Days are UTC days. No prompt or content (G-9).
 */
class AdminDashboard
{
    public const array RANGES = ['today', '7d', '30d', 'month', 'year', 'custom'];

    public const string DEFAULT_RANGE = '30d';

    private const int RECENT = 10;

    private const array OUTCOMES = ['completed', 'incomplete', 'failed'];

    public function __construct(private ActivityLabels $labels) {}

    /**
     * @return array{0: string, 1: CarbonImmutable, 2: CarbonImmutable} range, first day, last day
     */
    public function range(?string $range, ?string $from, ?string $to): array
    {
        $range = in_array($range, self::RANGES, true) ? $range : self::DEFAULT_RANGE;
        $today = CarbonImmutable::now('UTC')->startOfDay();
        $day = fn (?string $value): ?CarbonImmutable => $value !== null && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1
            ? CarbonImmutable::parse($value, 'UTC')->startOfDay()
            : null;

        if ($range === 'custom') {
            $start = $day($from);
            $end = $day($to) ?? $today;

            // A custom range needs a valid start; at most one year is charted.
            if ($start !== null && $start->lte($end)) {
                return ['custom', $start->max($end->subDays(365)), $end];
            }

            $range = self::DEFAULT_RANGE;
        }

        $start = match ($range) {
            'today' => $today,
            '7d' => $today->subDays(6),
            'month' => $today->startOfMonth(),
            'year' => $today->startOfYear(),
            default => $today->subDays(29),
        };

        return [$range, $start, $today];
    }

    /**
     * @return array<string, mixed>
     */
    public function stats(CarbonImmutable $from, CarbonImmutable $to): array
    {
        [$start, $end] = [$from, $to->addDay()];
        $users = User::query()->where('status', '!=', UserStatus::Deleted->value);
        $suspended = (clone $users)->where(fn (Builder $query) => $query
            ->where('suspended_permanently', true)
            ->orWhere('suspended_until', '>', now()))->count();
        $total = (clone $users)->count();
        $generations = Generation::query()
            ->whereIn('status', self::OUTCOMES)
            ->where('created_at', '>=', $start)->where('created_at', '<', $end)
            ->groupBy('status')
            ->selectRaw('status, COUNT(*) AS total')
            ->pluck('total', 'status');

        return [
            'total_users' => $total,
            'new_users' => (clone $users)->where('created_at', '>=', $start)->where('created_at', '<', $end)->count(),
            'active_users' => $total - $suspended,
            'suspended_users' => $suspended,
            'generations' => array_combine(self::OUTCOMES, array_map(fn (string $status): int => (int) ($generations[$status] ?? 0), self::OUTCOMES)),
            'credits_sold' => (int) CreditTransaction::query()
                ->where('type', CreditTransactionType::Purchase)
                ->where('created_at', '>=', $start)->where('created_at', '<', $end)
                ->sum('amount'),
            'revenue_cents' => (int) Payment::query()
                ->where('status', PaymentStatus::Paid)
                ->where('paid_at', '>=', $start)->where('paid_at', '<', $end)
                ->sum('amount_cents'),
        ];
    }

    /**
     * Ended generations per bucket and model: per hour for a single day, otherwise per day.
     *
     * @return array<string, mixed>
     */
    public function usage(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $unit = $from->isSameDay($to) ? 'hour' : 'day';
        $models = AiProviderModel::query()->orderByDesc('is_active_for_generation')->orderBy('id')->get(['model_id', 'label']);
        $format = $unit === 'hour' ? '%Y-%m-%d %H:00:00' : '%Y-%m-%d 00:00:00';
        $rows = Generation::query()
            ->whereIn('status', self::OUTCOMES)
            ->whereNotNull('model_id')
            ->where('created_at', '>=', $from)->where('created_at', '<', $to->addDay())
            ->groupByRaw("DATE_FORMAT(created_at, '{$format}'), model_id, status")
            ->selectRaw("DATE_FORMAT(created_at, '{$format}') AS bucket, model_id, status, COUNT(*) AS total")
            ->toBase()
            ->get();

        $empty = array_fill_keys(self::OUTCOMES, 0);
        $buckets = [];

        for ($at = $from; $at->lt($to->addDay()); $at = $unit === 'hour' ? $at->addHour() : $at->addDay()) {
            $buckets[$at->format('Y-m-d H:i:s')] = ['start' => $at->toIso8601ZuluString(), 'models' => $models->mapWithKeys(fn (AiProviderModel $model): array => [$model->model_id => $empty])->all()];
        }

        foreach ($rows as $row) {
            if (isset($buckets[$row->bucket])) {
                $buckets[$row->bucket]['models'][$row->model_id] ??= $empty;
                $buckets[$row->bucket]['models'][$row->model_id][$row->status] = (int) $row->total;
            }
        }

        return [
            'unit' => $unit,
            'models' => $models->map(fn (AiProviderModel $model): array => ['id' => $model->model_id, 'label' => $model->label])->values()->all(),
            'buckets' => array_values($buckets),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function payments(CarbonImmutable $from, CarbonImmutable $to): array
    {
        return array_values(Payment::query()
            ->with('user:id,name,status')
            ->where('created_at', '>=', $from)->where('created_at', '<', $to->addDay())
            ->latest('id')
            ->limit(self::RECENT)
            ->get()
            ->map(fn (Payment $payment): array => [
                'id' => $payment->id,
                'user_label' => self::userLabel($payment->user),
                'package_name' => (string) ($payment->package_snapshot['name'] ?? 'Credit package'),
                'amount_cents' => $payment->amount_cents,
                'currency' => 'usd',
                'status' => $payment->status->value,
                'created_at' => $payment->created_at?->toJSON(),
            ])->all());
    }

    /**
     * The widgets reloaded every 15 s (HLD A7 "Polling").
     *
     * @return array<string, mixed>
     */
    public function ops(): array
    {
        $hourAgo = now()->subHour();
        $models = AiProviderModel::query()->with('healthState')->orderByDesc('is_active_for_generation')->orderBy('id')->get();
        $attempts = GenerationAttempt::query()
            ->where('purpose', AttemptPurpose::User)
            ->where('started_at', '>=', $hourAgo)
            ->get(['provider_model_id', 'outcome', 'first_token_ms'])
            ->groupBy('provider_model_id');
        $leases = ProviderLease::query()->where('expires_at', '>', now())
            ->groupBy('provider_model_id')->selectRaw('provider_model_id, COUNT(*) AS total')->pluck('total', 'provider_model_id');
        $logs = AdminActivityLog::query()->with('admin:id,name')->latest('id')->limit(self::RECENT)->get();
        $labels = $this->labels->for($logs);

        return [
            'health' => $models->map(function (AiProviderModel $model) use ($attempts, $leases): array {
                $recent = $attempts->get($model->id, collect());
                $ended = $recent->filter(fn (GenerationAttempt $attempt): bool => $attempt->outcome !== null && $attempt->outcome !== AttemptOutcome::Cancelled);
                $firstTokens = $recent->pluck('first_token_ms')->filter(fn (mixed $ms): bool => $ms !== null)->sort()->values();

                return [
                    'model_id' => $model->model_id,
                    'is_active_model' => $model->is_active_for_generation,
                    'status' => $model->is_enabled ? ($model->healthState?->status->value ?? HealthStatus::Healthy->value) : HealthStatus::Disabled->value,
                    'last_observed_at' => $model->healthState?->last_observed_at?->toJSON(),
                    'success_rate_last_hour' => $ended->isEmpty() ? null : round($ended->where('outcome', AttemptOutcome::Completed)->count() / $ended->count(), 3),
                    'median_first_token_ms' => $firstTokens->isEmpty() ? null : (int) $firstTokens->median(),
                    'active_requests' => (int) ($leases[$model->id] ?? 0),
                    'max_concurrency' => $model->max_concurrency,
                ];
            })->values()->all(),
            'active_generations' => Generation::query()->whereIn('status', [GenerationStatus::Processing->value, GenerationStatus::Streaming->value])->count(),
            'queue_length' => Generation::query()->where('status', GenerationStatus::Queued)->count(),
            'activities' => $logs->map(fn (AdminActivityLog $log): array => [
                'id' => $log->id,
                'admin_name' => $log->admin->name ?? 'Server command',
                'action' => $log->action,
                'target_label' => $labels[$log->id],
                'created_at' => $log->created_at->toJSON(),
            ])->values()->all(),
            'messages' => ContactMessage::query()->latest('id')->limit(5)->get(['id', 'name', 'subject', 'status', 'created_at'])
                ->map(fn (ContactMessage $message): array => [
                    'id' => $message->id,
                    'name' => $message->name,
                    'subject' => $message->subject,
                    'status' => $message->status->value,
                    'created_at' => $message->created_at?->toJSON(),
                ])->values()->all(),
            'new_messages' => ContactMessage::query()->where('status', ContactMessageStatus::New)->count(),
        ];
    }

    /** "Name (#id)", or "Deleted user (#id)" for a tombstone. */
    public static function userLabel(?User $user): string
    {
        if ($user === null) {
            return 'Unknown user';
        }

        return $user->status === UserStatus::Deleted ? "Deleted user (#{$user->id})" : "{$user->name} (#{$user->id})";
    }
}
