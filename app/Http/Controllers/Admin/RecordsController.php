<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Admin\AdminAudit;
use App\Domain\Admin\AdminDashboard;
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
 * Admin Dashboard, Contact Messages and Transactions (HLD A7). Read-only apart from a message's
 * New/Read status. Props are closures, so the 15 s Dashboard poll computes only `ops`.
 */
class RecordsController extends Controller
{
    private const int PER_PAGE = 20;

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
