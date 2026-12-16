<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Admin\ActivityLabels;
use App\Domain\Admin\AdminAudit;
use App\Domain\Admin\AdminDashboard;
use App\Domain\Admin\Models\AdminActivityLog;
use App\Domain\Admin\Models\ErrorLog;
use App\Domain\Billing\Enums\CreditTransactionType;
use App\Domain\Billing\Enums\PaymentStatus;
use App\Domain\Billing\Models\CreditTransaction;
use App\Domain\Billing\Models\Payment;
use App\Domain\Identity\Enums\UserStatus;
use App\Domain\Support\Enums\ContactMessageStatus;
use App\Domain\Support\Models\ContactMessage;
use App\Http\Controllers\Controller;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Admin Dashboard, Contact Messages, Transactions and Activity Logs (HLD A7). Read-only apart from a
 * message's New/Read status. Props are closures, so the 15 s Dashboard poll computes only `ops`.
 */
class RecordsController extends Controller
{
    private const int PER_PAGE = 20;

    /** Shown for an audit entry with no admin: an operator command run on the server. */
    private const string SERVER_ACTOR = 'Server command';

    private const array LEVELS = ['warning', 'error', 'critical'];

    private const array CATEGORIES = ['app', 'auth', 'payment', 'provider', 'generation'];

    public function dashboard(Request $request, AdminDashboard $dashboard): Response
    {
        [$range, $from, $to] = $dashboard->range(self::text($request, 'range'), self::text($request, 'from'), self::text($request, 'to'));

        return Inertia::render('admin/Dashboard', [
            'filters' => ['range' => $range, 'from' => $from->toDateString(), 'to' => $to->toDateString()],
            'stats' => fn () => $dashboard->stats($from, $to),
            'usage' => fn () => $dashboard->usage($from, $to),
            'payments' => fn () => $dashboard->payments($from, $to),
            'ops' => fn () => $dashboard->ops(),
        ]);
    }

    public function messages(Request $request): Response
    {
        $status = ContactMessageStatus::tryFrom((string) $request->query('status'));
        $search = self::text($request, 'q');

        $messages = ContactMessage::query()
            ->when($search !== null, function (Builder $query) use ($search): void {
                $like = '%'.addcslashes((string) $search, '%_\\').'%';
                $query->where(fn (Builder $match) => $match->where('name', 'like', $like)->orWhere('email', 'like', $like)->orWhere('subject', 'like', $like));
            })
            ->when($status !== null, fn (Builder $query) => $query->where('status', $status))
            ->latest('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString()
            ->through(fn (ContactMessage $message): array => self::message($message));

        $open = ContactMessage::query()->find((int) $request->query('message', '0'));

        return Inertia::render('admin/Messages', [
            'messages' => $messages,
            'filters' => ['status' => $status?->value, 'q' => $search],
            'counts' => [
                'all' => ContactMessage::query()->count(),
                'new' => ContactMessage::query()->where('status', ContactMessageStatus::New)->count(),
            ],
            'openMessage' => $open === null ? null : self::message($open),
        ]);
    }

    public function updateMessage(Request $request, ContactMessage $message, AdminAudit $audit): JsonResponse
    {
        $status = ContactMessageStatus::from($request->validate(['status' => ['required', Rule::enum(ContactMessageStatus::class)]])['status']);
        $before = $message->status;

        if ($before !== $status) {
            $message->forceFill(['status' => $status])->save();
            $audit->record($request->user(), 'message.status_changed', 'message', $message->id, ['status' => $before->value], ['status' => $status->value]);
        }

        return response()->json(['message' => $status === ContactMessageStatus::Read ? 'Marked as read' : 'Marked as new']);
    }

    public function transactions(Request $request): Response
    {
        $type = CreditTransactionType::tryFrom((string) $request->query('type'));
        $status = PaymentStatus::tryFrom((string) $request->query('status'));
        $filters = [
            'tab' => $request->query('tab') === 'payments' ? 'payments' : 'ledger',
            'q' => self::text($request, 'q'),
            'type' => $type?->value,
            'status' => $status?->value,
            'from' => self::day($request, 'from'),
            'to' => self::day($request, 'to'),
        ];

        $ledger = $this->between(CreditTransaction::query(), $filters)
            ->with(['user:id,name,status', 'admin:id,name'])
            ->when($type !== null, fn (Builder $query) => $query->where('type', $type))
            ->latest('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        $payments = $this->between(Payment::query(), $filters)
            ->with('user:id,name,status')
            ->when($status !== null, fn (Builder $query) => $query->where('status', $status))
            ->latest('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        $deleted = $ledger->getCollection()->pluck('user')->merge($payments->getCollection()->pluck('user'))
            ->filter(fn (mixed $user): bool => $user?->status === UserStatus::Deleted)
            ->pluck('id')->unique()->values()->all();

        return Inertia::render('admin/Transactions', [
            'filters' => $filters,
            'ledger' => $ledger->through(fn (CreditTransaction $entry): array => [
                'id' => $entry->id,
                'user_id' => $entry->user_id,
                'user_label' => AdminDashboard::userLabel($entry->user),
                'type' => $entry->type->value,
                'amount' => $entry->amount,
                'balance_before' => $entry->balance_before,
                'balance_after' => $entry->balance_after,
                'reference_type' => $entry->reference_type,
                'reference_id' => $entry->reference_id,
                'admin_name' => $entry->admin?->name,
                'reason' => $entry->reason,
                'created_at' => $entry->created_at?->toJSON(),
            ]),
            'payments' => $payments->through(fn (Payment $payment): array => [
                'id' => $payment->id,
                'user_id' => $payment->user_id,
                'user_label' => AdminDashboard::userLabel($payment->user),
                'package_name' => (string) ($payment->package_snapshot['name'] ?? 'Credit package'),
                'credits' => $payment->credits,
                'amount_cents' => $payment->amount_cents,
                'currency' => 'usd',
                'status' => $payment->status->value,
                'stripe_session_id' => (string) $payment->stripe_session_id,
                'stripe_payment_intent_id' => $payment->stripe_payment_intent_id,
                'livemode' => $payment->livemode,
                'credit_outcome' => $payment->credit_outcome?->value,
                'stripe_paid_detected_at' => $payment->stripe_paid_detected_at?->toJSON(),
                'paid_at' => $payment->paid_at?->toJSON(),
                'created_at' => $payment->created_at?->toJSON(),
            ]),
            'deletedUserIds' => $deleted,
        ]);
    }

    /** Admin Activity and System Errors (A7 row 8, G-2): both read-only, filtered by UTC day. */
    public function logs(Request $request, ActivityLabels $labels): Response
    {
        $level = self::text($request, 'level');
        $category = self::text($request, 'category');
        $filters = [
            'tab' => $request->query('tab') === 'errors' ? 'errors' : 'activity',
            'admin' => self::text($request, 'admin'),
            'action' => self::text($request, 'action'),
            'target' => self::text($request, 'target'),
            'level' => in_array($level, self::LEVELS, true) ? $level : null,
            'category' => in_array($category, self::CATEGORIES, true) ? $category : null,
            'critical' => $request->boolean('critical'),
            'from' => self::day($request, 'from'),
            'to' => self::day($request, 'to'),
        ];

        $logs = AdminActivityLog::query()
            ->with('admin:id,name')
            ->when($filters['admin'] !== null, fn (Builder $query) => $filters['admin'] === self::SERVER_ACTOR
                ? $query->whereNull('admin_id')
                : $query->whereHas('admin', fn (Builder $admin) => $admin->where('name', $filters['admin'])))
            ->when($filters['action'] !== null, fn (Builder $query) => $query->where('action', $filters['action']))
            ->when($filters['target'] !== null, fn (Builder $query) => $query->where('target_type', $filters['target']))
            ->when($filters['from'] !== null, fn (Builder $query) => $query->where('created_at', '>=', CarbonImmutable::parse((string) $filters['from'], 'UTC')))
            ->when($filters['to'] !== null, fn (Builder $query) => $query->where('created_at', '<', CarbonImmutable::parse((string) $filters['to'], 'UTC')->addDay()))
            ->latest('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();
        $targetLabels = $labels->for($logs->getCollection());

        // A group belongs to the days it was last seen in.
        $errors = ErrorLog::query()
            ->when($filters['level'] !== null, fn (Builder $query) => $query->where('level', $filters['level']))
            ->when($filters['critical'], fn (Builder $query) => $query->where('level', 'critical'))
            ->when($filters['category'] !== null, fn (Builder $query) => $query->where('category', $filters['category']))
            ->when($filters['from'] !== null, fn (Builder $query) => $query->where('last_seen', '>=', CarbonImmutable::parse((string) $filters['from'], 'UTC')))
            ->when($filters['to'] !== null, fn (Builder $query) => $query->where('last_seen', '<', CarbonImmutable::parse((string) $filters['to'], 'UTC')->addDay()))
            ->orderByDesc('last_seen')
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        return Inertia::render('admin/ActivityLogs', [
            'filters' => $filters,
            'logs' => $logs->through(fn (AdminActivityLog $log): array => [
                'id' => $log->id,
                'admin_name' => $log->admin->name ?? self::SERVER_ACTOR,
                'action' => $log->action,
                'target_type' => (string) $log->target_type,
                'target_id' => $log->target_id,
                'target_label' => $targetLabels[$log->id],
                'before' => $log->before,
                'after' => $log->after,
                'ip' => $log->ip ?? '—',
                'created_at' => $log->created_at->toJSON(),
            ]),
            'errors' => $errors->through(fn (ErrorLog $error): array => [
                'id' => $error->id,
                'level' => $error->level,
                'category' => $error->category,
                'message' => $error->message,
                'first_seen' => $error->first_seen->toJSON(),
                'last_seen' => $error->last_seen->toJSON(),
                'count' => $error->count,
                'alert_sent' => $error->alerts_sent > 0,
                'context' => (object) array_map(
                    fn (mixed $value): mixed => is_scalar($value) || $value === null ? $value : json_encode($value),
                    $error->context ?? [],
                ),
            ]),
            'options' => [
                'admins' => AdminActivityLog::query()->with('admin:id,name')->select('admin_id')->distinct()->get()
                    ->map(fn (AdminActivityLog $log): string => $log->admin->name ?? self::SERVER_ACTOR)
                    ->unique()->sort()->values()->all(),
                'actions' => AdminActivityLog::query()->distinct()->orderBy('action')->pluck('action')->all(),
                'targets' => AdminActivityLog::query()->whereNotNull('target_type')->distinct()->orderBy('target_type')->pluck('target_type')->all(),
            ],
        ]);
    }

    /**
     * User search and UTC days, shared by both tabs.
     *
     * @template TModel of CreditTransaction|Payment
     *
     * @param  Builder<TModel>  $query
     * @param  array{q: string|null, from: string|null, to: string|null}  $filters
     * @return Builder<TModel>
     */
    private function between(Builder $query, array $filters): Builder
    {
        return $query
            ->when($filters['q'] !== null, function (Builder $query) use ($filters): void {
                $like = '%'.addcslashes((string) $filters['q'], '%_\\').'%';
                $query->whereHas('user', fn (Builder $user) => $user->where('name', 'like', $like)->orWhere('email', 'like', $like));
            })
            ->when($filters['from'] !== null, fn (Builder $query) => $query->where('created_at', '>=', CarbonImmutable::parse((string) $filters['from'], 'UTC')))
            ->when($filters['to'] !== null, fn (Builder $query) => $query->where('created_at', '<', CarbonImmutable::parse((string) $filters['to'], 'UTC')->addDay()));
    }

    /**
     * @return array<string, mixed>
     */
    private static function message(ContactMessage $message): array
    {
        return [
            'id' => $message->id,
            'name' => $message->name,
            'email' => $message->email,
            'subject' => $message->subject,
            'message' => $message->message,
            'status' => $message->status->value,
            'created_at' => $message->created_at?->toJSON(),
        ];
    }

    private static function text(Request $request, string $key): ?string
    {
        $value = $request->query($key);

        return is_string($value) && trim($value) !== '' ? mb_substr(trim($value), 0, 100) : null;
    }

    private static function day(Request $request, string $key): ?string
    {
        $value = $request->query($key);

        return is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1 ? $value : null;
    }
}
