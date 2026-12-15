<?php

namespace App\Domain\Admin;

use App\Domain\Admin\Models\AdminActivityLog;
use App\Domain\Billing\Enums\CreditTransactionType;
use App\Domain\Billing\Enums\PaymentStatus;
use App\Domain\Billing\Models\CreditTransaction;
use App\Domain\Billing\Models\Payment;
use App\Domain\Generation\Enums\GenerationStatus;
use App\Domain\Generation\Enums\ToneType;
use App\Domain\Generation\Models\Generation;
use App\Domain\Generation\Models\GenerationAttempt;
use App\Domain\Identity\Enums\LoginEventType;
use App\Domain\Identity\Enums\UserRole;
use App\Domain\Identity\Enums\UserStatus;
use App\Domain\Identity\Models\LoginEvent;
use App\Domain\Identity\Models\UserSuspension;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * Admin Users and User Detail data (HLD A7, B5.3, B5.4). Metadata only: never a prompt, a title,
 * generated text or a custom tone's text (G-9). Generation ledger rows read "Generation #id".
 *
 * @phpstan-type DetailFilters array{tab: string, status: string|null, type: string|null, from: string|null, to: string|null}
 */
class AdminUserDirectory
{
    public const int PER_PAGE = 20;

    public const array STATUSES = ['active', 'suspended', 'unverified'];

    public const array TABS = ['overview', 'content', 'credits', 'activity', 'actions'];

    private const int ACTIVITY_LIMIT = 100;

    /**
     * Users page: every account that isn't deleted, newest first.
     *
     * @return LengthAwarePaginator<int, mixed>
     */
    public function paginate(?string $search, ?string $status): LengthAwarePaginator
    {
        $page = $this->listQuery()
            ->when($search !== null, function (Builder $query) use ($search): void {
                $like = '%'.addcslashes((string) $search, '%_\\').'%';
                $query->where(fn (Builder $match) => $match->where('name', 'like', $like)->orWhere('email', 'like', $like));
            })
            ->when($status === 'suspended', fn (Builder $query) => $this->whereSuspended($query))
            ->when($status === 'active', fn (Builder $query) => $this->whereNotSuspended($query)->whereNotNull('email_verified_at'))
            ->when($status === 'unverified', fn (Builder $query) => $this->whereNotSuspended($query)->whereNull('email_verified_at'))
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        return $page->through(fn (User $user): array => $this->row($user));
    }

    public function total(): int
    {
        return User::query()->where('status', '!=', UserStatus::Deleted->value)->count();
    }

    /**
     * @return array<string, mixed>
     */
    public function detail(User $user): array
    {
        $user = $this->listQuery()->whereKey($user->id)->firstOrFail();
        $wallet = $user->wallet;
        $balance = (int) $wallet?->balance;
        $reserved = (int) $wallet?->reserved;
        $lastLogin = LoginEvent::query()
            ->where('user_id', $user->id)
            ->whereIn('type', [LoginEventType::Login->value, LoginEventType::Google->value])
            ->latest('id')
            ->first();
        $counts = Generation::query()
            ->where('user_id', $user->id)
            ->selectRaw('SUM(status = ?) AS incomplete, SUM(status = ?) AS failed', [GenerationStatus::Incomplete->value, GenerationStatus::Failed->value])
            ->first();
        $payments = Payment::query()
            ->where('user_id', $user->id)
            ->selectRaw('SUM(status = ?) AS paid, SUM(status = ?) AS failed', [PaymentStatus::Paid->value, PaymentStatus::Failed->value])
            ->first();

        return [
            ...$this->row($user),
            'email_verified' => $user->email_verified_at !== null,
            'balance' => $balance,
            'reserved' => $reserved,
            'purchased_credits' => (int) CreditTransaction::query()->where('user_id', $user->id)->where('type', CreditTransactionType::Purchase)->sum('amount'),
            'paid_payments' => (int) $payments?->getAttribute('paid'),
            'failed_payments' => (int) $payments?->getAttribute('failed'),
            'incomplete_count' => (int) $counts?->getAttribute('incomplete'),
            'failed_count' => (int) $counts?->getAttribute('failed'),
            'custom_tones_count' => $user->customTones()->count(),
            'signup_bonus_at' => $user->signup_bonus_granted_at?->toJSON(),
            'last_login' => $lastLogin === null ? null : ['at' => $lastLogin->created_at?->toJSON(), 'ip' => (string) $lastLogin->ip],
            'theme' => $user->theme,
            'has_active_generation' => Generation::query()->where('active_user_id', $user->id)->exists(),
            'suspensions' => $this->suspensions($user),
        ];
    }

    /**
     * Content History tab: metadata of every generation, whatever its status.
     *
     * @param  DetailFilters  $filters
     * @return LengthAwarePaginator<int, mixed>
     */
    public function generations(User $user, array $filters): LengthAwarePaginator
    {
        $page = Generation::query()
            ->where('user_id', $user->id)
            ->when($filters['status'] !== null, fn (Builder $query) => $query->where('status', $filters['status']))
            ->when($filters['from'] !== null, fn (Builder $query) => $query->where('created_at', '>=', CarbonImmutable::parse((string) $filters['from'])->startOfDay()))
            ->when($filters['to'] !== null, fn (Builder $query) => $query->where('created_at', '<', CarbonImmutable::parse((string) $filters['to'])->addDay()->startOfDay()))
            ->with('content:id,generation_id')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE, ['id', 'template_id', 'tone_type', 'language', 'snapshot', 'status', 'model_id', 'created_at', 'completed_at'])
            ->withQueryString();

        $attempts = GenerationAttempt::query()
            ->whereIn('generation_id', $page->getCollection()->pluck('id'))
            ->orderBy('attempt_no')
            ->get(['generation_id', 'input_tokens', 'output_tokens', 'error_class'])
            ->keyBy('generation_id');

        return $page->through(function (Generation $generation) use ($attempts): array {
            $snapshot = (array) $generation->snapshot;
            $attempt = $attempts->get($generation->id);

            return [
                'id' => $generation->id,
                'content_id' => $generation->content?->id === null ? null : (string) $generation->content->id,
                'template_name' => (string) data_get($snapshot, 'template.name', 'Template'),
                'tone_name' => (string) data_get($snapshot, 'tone.name', 'Tone'),
                'language' => $generation->language,
                'status' => $generation->status->value,
                'model_id' => $generation->model_id,
                'input_tokens' => $attempt?->input_tokens,
                'output_tokens' => $attempt?->output_tokens,
                'error_class' => $attempt?->error_class,
                'created_at' => $generation->created_at?->toJSON(),
                'completed_at' => $generation->completed_at?->toJSON(),
                'custom_tone' => $generation->tone_type === ToneType::Custom,
                'template_deleted' => $generation->template_id === null,
            ];
        });
    }

    /**
     * Credit Transactions tab: ledger rows plus purchases that were never paid.
     *
     * @param  DetailFilters  $filters
     * @return LengthAwarePaginator<int, mixed>
     */
    public function transactions(User $user, array $filters): LengthAwarePaginator
    {
        $types = match ($filters['type']) {
            null => null,
            'generation' => [CreditTransactionType::Generation->value, CreditTransactionType::GenerationCancelled->value],
            default => [$filters['type']],
        };

        $rows = DB::table('credit_transactions')
            ->selectRaw("'ledger' AS source, id, created_at")
            ->where('user_id', $user->id)
            ->when($types !== null, fn (QueryBuilder $query) => $query->whereIn('type', $types));

        if ($filters['type'] === null || $filters['type'] === 'purchase') {
            $rows->unionAll(DB::table('payments')
                ->selectRaw("'payment' AS source, id, created_at")
                ->where('user_id', $user->id)
                ->whereIn('status', [PaymentStatus::Pending->value, PaymentStatus::Failed->value]));
        }

        $page = DB::query()->fromSub($rows, 'history')
            ->orderByDesc('created_at')
            ->orderByDesc('source')
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        $collection = $page->getCollection();
        $ledger = CreditTransaction::query()->with('admin:id,name')->whereKey($collection->where('source', 'ledger')->pluck('id'))->get()->keyBy('id');
        $paymentIds = [
            ...$collection->where('source', 'payment')->pluck('id'),
            ...$ledger->where('reference_type', 'payment')->pluck('reference_id')->map(fn (mixed $id): int => (int) $id),
        ];
        $payments = Payment::query()->whereKey($paymentIds)->get()->keyBy('id');

        return $page->setCollection($collection->map(function (stdClass $row) use ($ledger, $payments): array {
            if ($row->source === 'payment') {
                $payment = $payments[$row->id];

                return $this->entry("payment:{$payment->id}", $payment->created_at?->toJSON(), 'purchase', $this->purchase($payment), 0, null, $payment);
            }

            $entry = $ledger[$row->id];
            $payment = $entry->reference_type === 'payment' ? $payments->get((int) $entry->reference_id) : null;

            return $this->entry("ledger:{$entry->id}", $entry->created_at?->toJSON(), $entry->type->value, $this->reference($entry, $payment), $entry->amount, $entry->balance_after, $payment);
        }));
    }

    /**
     * Account Activity tab: sign-ins and suspensions, newest first.
     *
     * @return list<array<string, mixed>>
     */
    public function activity(User $user): array
    {
        $logins = LoginEvent::query()
            ->where('user_id', $user->id)
            ->latest('id')
            ->limit(self::ACTIVITY_LIMIT)
            ->get()
            ->map(fn (LoginEvent $event): array => [
                'key' => "login:{$event->id}",
                'created_at' => $event->created_at?->toJSON(),
                'event' => $event->type === LoginEventType::Google ? 'login' : $event->type->value,
                'method' => match ($event->type) {
                    LoginEventType::Google => 'google',
                    LoginEventType::Logout => null,
                    default => 'password',
                },
                'ip' => $event->ip,
                'detail' => (string) $event->user_agent,
            ]);

        $suspensions = collect($this->suspensions($user))->flatMap(fn (array $suspension): array => array_filter([
            [
                'key' => "suspension:{$suspension['id']}",
                'created_at' => $suspension['starts_at'],
                'event' => 'suspended',
                'method' => null,
                'ip' => null,
                'detail' => "by {$suspension['admin_name']} · sessions revoked",
            ],
            $suspension['ended_at'] === null ? null : [
                'key' => "ended:{$suspension['id']}",
                'created_at' => $suspension['ended_at'],
                'event' => 'suspension_ended',
                'method' => null,
                'ip' => null,
                'detail' => $suspension['end_reason'] ?? 'End date passed',
            ],
        ]));

        return array_values($logins->concat($suspensions)->sortByDesc('created_at')->all());
    }

    /**
     * Admin Actions tab: audit entries about this user.
     *
     * @return list<array<string, mixed>>
     */
    public function actions(User $user): array
    {
        return array_values(AdminActivityLog::query()
            ->with('admin:id,name')
            ->where('target_type', 'user')
            ->where('target_id', $user->id)
            ->latest('id')
            ->limit(self::ACTIVITY_LIMIT)
            ->get()
            ->map(fn (AdminActivityLog $log): array => [
                'id' => $log->id,
                'admin_name' => $log->admin->name ?? 'Server command',
                'action' => $log->action,
                'target_type' => 'user',
                'target_id' => $user->id,
                'target_label' => $user->status === UserStatus::Deleted ? "Deleted user #{$user->id}" : "User #{$user->id} {$user->name}",
                'before' => $log->before,
                'after' => $log->after,
                'ip' => (string) $log->ip,
                'created_at' => $log->created_at->toJSON(),
            ])
            ->all());
    }

    /**
     * @return Builder<User>
     */
    private function listQuery(): Builder
    {
        return User::query()
            ->where('status', '!=', UserStatus::Deleted->value)
            ->with(['wallet', 'socialAccounts:id,user_id,provider'])
            ->withCount('generations');
    }

    /**
     * @param  Builder<User>  $query
     * @return Builder<User>
     */
    private function whereSuspended(Builder $query): Builder
    {
        return $query->where(fn (Builder $suspended) => $suspended
            ->where('suspended_permanently', true)
            ->orWhere('suspended_until', '>', now()));
    }

    /**
     * @param  Builder<User>  $query
     * @return Builder<User>
     */
    private function whereNotSuspended(Builder $query): Builder
    {
        return $query->where('suspended_permanently', false)
            ->where(fn (Builder $active) => $active->whereNull('suspended_until')->orWhere('suspended_until', '<=', now()));
    }

    /**
     * @return array<string, mixed>
     */
    private function row(User $user): array
    {
        $wallet = $user->wallet;
        $methods = $user->password !== null ? ['password'] : [];

        if ($user->socialAccounts->isNotEmpty()) {
            $methods[] = 'google';
        }

        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => (string) $user->email,
            'role' => $user->role === UserRole::SuperAdmin ? 'superadmin' : 'user',
            'status' => match (true) {
                $user->isSuspended() => 'suspended',
                $user->email_verified_at === null => 'unverified',
                default => 'active',
            },
            'suspended_until' => $user->isSuspended() && ! $user->suspended_permanently ? $user->suspended_until?->toJSON() : null,
            'sign_in_methods' => $methods,
            'two_factor_enabled' => $user->two_factor_confirmed_at !== null,
            'available_credits' => (int) $wallet?->balance - (int) $wallet?->reserved,
            'generations_count' => (int) $user->getAttribute('generations_count'),
            'created_at' => $user->created_at?->toJSON(),
        ];
    }

    /**
     * Suspension history, newest first.
     *
     * @return list<array<string, mixed>>
     */
    private function suspensions(User $user): array
    {
        return array_values(UserSuspension::query()
            ->with('admin:id,name')
            ->where('user_id', $user->id)
            ->latest('starts_at')
            ->latest('id')
            ->get()
            ->map(fn (UserSuspension $suspension): array => [
                'id' => $suspension->id,
                'type' => $suspension->type->value,
                'starts_at' => $suspension->starts_at->toJSON(),
                'ends_at' => $suspension->ends_at?->toJSON(),
                'reason' => $suspension->reason,
                'admin_name' => (string) $suspension->admin?->name,
                'ended_at' => $suspension->ended_at?->toJSON(),
                'end_reason' => $suspension->end_reason,
            ])
            ->all());
    }

    /**
     * @return array<string, mixed>
     */
    private function entry(string $key, ?string $at, string $type, string $reference, int $credits, ?int $balanceAfter, ?Payment $payment): array
    {
        return [
            'key' => $key,
            'created_at' => $at,
            'type' => $type,
            'reference' => $reference,
            'credits' => $credits,
            'balance_after' => $balanceAfter,
            'payment' => $payment === null ? null : ['status' => $payment->status->value, 'amount_cents' => $payment->amount_cents],
        ];
    }

    private function reference(CreditTransaction $entry, ?Payment $payment): string
    {
        $admin = $entry->admin->name ?? 'admin';

        return match ($entry->type) {
            CreditTransactionType::SignupBonus => 'Email verified',
            CreditTransactionType::Generation => "Generation #{$entry->reference_id}",
            CreditTransactionType::GenerationCancelled => "Generation #{$entry->reference_id} · cancelled after output started",
            CreditTransactionType::Purchase => $payment === null ? 'Credit purchase' : $this->purchase($payment),
            CreditTransactionType::AdminAdjustment => ($entry->amount > 0 ? 'Compensation (+)' : 'Correction (−)')." · {$entry->reason} · by {$admin}",
            CreditTransactionType::AccountDeletionForfeit => 'Account deleted',
        };
    }

    private function purchase(Payment $payment): string
    {
        return ($payment->package_snapshot['name'] ?? 'Credit package')." · {$payment->credits} credits";
    }
}
