<?php

namespace App\Domain\Billing;

use App\Domain\Billing\Enums\CreditTransactionType;
use App\Domain\Billing\Enums\PaymentStatus;
use App\Domain\Billing\Models\CreditTransaction;
use App\Domain\Billing\Models\Payment;
use App\Domain\Content\Models\Content;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * One user's unified history (HLD U5, C3): ledger rows UNION payments that have no ledger row
 * (Pending, Failed), sorted and paginated in SQL. A paid purchase is its ledger row only.
 *
 * @phpstan-type Filters array{type: ?string, from: ?string, to: ?string}
 */
class TransactionHistory
{
    public const int PER_PAGE = 20;

    private const int DESCRIPTION_LENGTH = 200;

    /**
     * @param  Filters  $filters  the days are calendar days in $timezone, both included
     * @return LengthAwarePaginator<int, mixed>
     */
    public function paginate(User $user, array $filters, string $timezone): LengthAwarePaginator
    {
        $rows = $this->ledger($user, $filters, $timezone);

        if ($filters['type'] === null || $filters['type'] === 'purchase') {
            $rows->unionAll($this->unsettledPayments($user, $filters, $timezone));
        }

        $page = DB::query()
            ->fromSub($rows, 'history')
            ->orderByDesc('created_at')
            ->orderByDesc('source')
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        return $page->setCollection($this->rows($user, $page->getCollection()));
    }

    /** Credits granted from Paid purchases (G-38). */
    public function totalPurchased(User $user): int
    {
        return (int) CreditTransaction::query()
            ->where('user_id', $user->getKey())
            ->where('type', CreditTransactionType::Purchase)
            ->sum('amount');
    }

    /** @param Filters $filters */
    private function ledger(User $user, array $filters, string $timezone): Builder
    {
        $types = match ($filters['type']) {
            null => null,
            // A cancel charged after output started counts as a generation (D-031).
            'generation' => [CreditTransactionType::Generation->value, CreditTransactionType::GenerationCancelled->value],
            default => [$filters['type']],
        };

        return $this->between(
            DB::table('credit_transactions')
                ->selectRaw("'ledger' AS source, id, created_at")
                ->where('user_id', $user->getKey())
                ->when($types !== null, fn (Builder $query) => $query->whereIn('type', $types)),
            $filters, $timezone,
        );
    }

    /** @param Filters $filters */
    private function unsettledPayments(User $user, array $filters, string $timezone): Builder
    {
        return $this->between(
            DB::table('payments')
                ->selectRaw("'payment' AS source, id, created_at")
                ->where('user_id', $user->getKey())
                ->whereIn('status', [PaymentStatus::Pending->value, PaymentStatus::Failed->value]),
            $filters, $timezone,
        );
    }

    /** @param Filters $filters */
    private function between(Builder $query, array $filters, string $timezone): Builder
    {
        if ($filters['from'] !== null) {
            $query->where('created_at', '>=', CarbonImmutable::parse($filters['from'], $timezone)->startOfDay()->utc());
        }

        if ($filters['to'] !== null) {
            $query->where('created_at', '<', CarbonImmutable::parse($filters['to'], $timezone)->addDay()->startOfDay()->utc());
        }

        return $query;
    }

    /**
     * Loads one page of rows, in the same order.
     *
     * @param  Collection<int, mixed>  $page
     * @return Collection<int, array<string, mixed>>
     */
    private function rows(User $user, Collection $page): Collection
    {
        $ledger = CreditTransaction::query()
            ->whereKey($page->where('source', 'ledger')->pluck('id'))
            ->get()
            ->keyBy('id');

        $references = fn (string $type): array => $ledger->where('reference_type', $type)->pluck('reference_id')->all();

        $payments = Payment::query()
            ->where('user_id', $user->getKey())
            ->whereKey([...$page->where('source', 'payment')->pluck('id'), ...$references('payment')])
            ->get()
            ->keyBy('id');

        $contents = Content::query()
            ->where('user_id', $user->getKey())
            ->whereIn('generation_id', $references('generation'))
            ->get(['id', 'generation_id', 'title'])
            ->keyBy('generation_id');

        return $page->map(fn (mixed $row): array => $row->source === 'payment'
            ? $this->paymentRow($payments[$row->id])
            : $this->ledgerRow(
                $ledger[$row->id],
                $ledger[$row->id]->reference_type === 'payment' ? $payments->get((int) $ledger[$row->id]->reference_id) : null,
                $contents->get((string) $ledger[$row->id]->reference_id),
            ));
    }

    /**
     * @return array<string, mixed>
     */
    private function ledgerRow(CreditTransaction $entry, ?Payment $payment, ?Content $content): array
    {
        $isGeneration = $entry->type === CreditTransactionType::Generation;

        return [
            'key' => "ledger:{$entry->id}",
            'created_at' => $entry->created_at?->toJSON(),
            'type' => $entry->type->value,
            'description' => match ($entry->type) {
                CreditTransactionType::SignupBonus => 'Signup bonus',
                CreditTransactionType::Generation => Str::limit($content->title ?? 'Content deleted', self::DESCRIPTION_LENGTH),
                CreditTransactionType::GenerationCancelled => 'Cancelled generation (output had started)',
                CreditTransactionType::Purchase => $payment === null ? 'Credit purchase' : $this->purchase($payment),
                CreditTransactionType::AdminAdjustment => (string) $entry->reason,
                CreditTransactionType::AccountDeletionForfeit => 'Account deleted',
            },
            'credits' => $entry->amount,
            'balance_after' => $entry->balance_after,
            'amount_cents' => $payment?->amount_cents,
            'currency' => $payment?->currency,
            'payment_status' => $payment?->status->value,
            'content_id' => $isGeneration ? $content?->id : null,
            'content_deleted' => $isGeneration && $content === null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function paymentRow(Payment $payment): array
    {
        return [
            'key' => "payment:{$payment->id}",
            'created_at' => $payment->created_at?->toJSON(),
            'type' => CreditTransactionType::Purchase->value,
            'description' => $this->purchase($payment),
            'credits' => 0,
            'balance_after' => null,
            'amount_cents' => $payment->amount_cents,
            'currency' => $payment->currency,
            'payment_status' => $payment->status->value,
            'content_id' => null,
            'content_deleted' => false,
        ];
    }

    private function purchase(Payment $payment): string
    {
        return "{$payment->package_snapshot['name']} · {$payment->credits} credits";
    }
}
