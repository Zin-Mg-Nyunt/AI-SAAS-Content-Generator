<?php

namespace App\Http\Controllers;

use App\Domain\Billing\Enums\PaymentStatus;
use App\Domain\Billing\Models\Payment;
use App\Domain\Billing\Models\Wallet;
use App\Domain\Billing\TransactionHistory;
use App\Domain\Catalog\LandingCatalog;
use App\Http\Requests\BillingIndexRequest;
use App\Models\User;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Credit & Billing (HLD A6 U5, U5a). Read-only: coming back from Stripe only shows the payment's
 * status and never adds credits (B3.2).
 */
class BillingController extends Controller
{
    public function __invoke(BillingIndexRequest $request, TransactionHistory $history, LandingCatalog $catalog): Response
    {
        /** @var User $user */
        $user = $request->user();
        $filters = $request->filters();
        $payment = $this->returnedPayment($request, $user);

        return Inertia::render('user/Billing', [
            'balance' => function () use ($user): array {
                $wallet = Wallet::query()->whereKey($user->getKey())->firstOrFail();

                return ['balance' => $wallet->balance, 'reserved' => $wallet->reserved, 'available' => $wallet->available()];
            },
            'totalPurchased' => fn (): int => $history->totalPurchased($user),
            'packages' => fn (): array => $catalog->packages(),
            'selectedPackageId' => function () use ($request, $payment, $catalog): ?int {
                $wanted = $payment->package_id ?? $request->packageId();

                return in_array($wanted, array_column($catalog->packages(), 'id'), true) ? $wanted : null;
            },
            'transactions' => fn () => $history->paginate($user, $filters, $request->timezone()),
            'filters' => $filters,
            'checkout' => $payment === null ? null : $this->checkout($request, $payment),
        ]);
    }

    /** Only the user's own payment; someone else's id shows nothing. */
    private function returnedPayment(BillingIndexRequest $request, User $user): ?Payment
    {
        if ($request->checkoutReturn() === null || $request->paymentId() === null) {
            return null;
        }

        return Payment::query()->where('user_id', $user->getKey())->whereKey($request->paymentId())->first();
    }

    /**
     * @return array<string, mixed>
     */
    private function checkout(BillingIndexRequest $request, Payment $payment): array
    {
        // Going back from Stripe after paying can land on the cancel address: say it was paid.
        if ($request->checkoutReturn() === 'cancel' && $payment->status !== PaymentStatus::Paid) {
            return ['status' => 'cancelled'];
        }

        return [
            'status' => $payment->status->value,
            'package_name' => $payment->package_snapshot['name'],
            'credits' => $payment->credits,
            'amount_cents' => $payment->amount_cents,
            'currency' => $payment->currency,
            'created_at' => $payment->created_at?->toJSON(),
        ];
    }
}
