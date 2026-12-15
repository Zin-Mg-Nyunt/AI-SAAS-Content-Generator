<?php

namespace App\Domain\Billing\Actions;

use App\Domain\Admin\SettingsRepository;
use App\Domain\Billing\Enums\PaymentStatus;
use App\Domain\Billing\Exceptions\CheckoutRejected;
use App\Domain\Billing\Models\CreditPackage;
use App\Domain\Billing\Models\Payment;
use App\Domain\Billing\StripeCheckout;
use App\Domain\Billing\StripeConfig;
use App\Domain\Identity\Enums\UserStatus;
use App\Models\User;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Stripe\Checkout\Session;
use Stripe\Exception\ApiErrorException;
use Stripe\Exception\InvalidRequestException;

/**
 * Starts or resumes one purchase attempt and returns its Stripe Checkout URL (HLD B3.2, B3.3 A).
 * One attempt (user + purchase_request_id) is one payment and one session, however often it is
 * sent. The price and credits come from the package in the database and are copied to the payment.
 * Nothing here grants credits or marks a payment Paid; only the verified webhook does.
 */
class StartCheckout
{
    public function __construct(
        private StripeCheckout $stripe,
        private SettingsRepository $settings,
    ) {}

    /**
     * @throws CheckoutRejected
     * @throws ValidationException
     */
    public function handle(User $user, int $packageId, string $purchaseRequestId): string
    {
        $maintenance = $this->settings->group('maintenance');

        if (filter_var($maintenance['enabled'], FILTER_VALIDATE_BOOL)) {
            throw CheckoutRejected::maintenance((string) $maintenance['message']);
        }

        if (! StripeConfig::isConfigured()) {
            throw CheckoutRejected::notConfigured();
        }

        $payment = $this->payment($user, $packageId, $purchaseRequestId);

        // Simultaneous repeats wait here, then reuse the session the first one opened.
        $seconds = (int) config('billing.stripe_timeout_seconds');

        try {
            return Cache::lock("checkout:{$payment->id}", $seconds * 3)
                ->block(max(1, $seconds - 1), fn (): string => $this->checkoutUrl($payment));
        } catch (LockTimeoutException) {
            throw CheckoutRejected::stripeUnavailable();
        }
    }

    /** The attempt's payment, created Pending the first time. Under the user lock (HLD C3). */
    private function payment(User $user, int $packageId, string $purchaseRequestId): Payment
    {
        return DB::transaction(function () use ($user, $packageId, $purchaseRequestId): Payment {
            $owner = User::query()->whereKey($user->getKey())->lockForUpdate()->firstOrFail();

            if ($owner->status === UserStatus::Deleted || $owner->isSuspended()) {
                throw CheckoutRejected::accountUnavailable($owner->suspensionMessage());
            }

            $payment = Payment::query()
                ->where('user_id', $owner->getKey())
                ->where('purchase_request_id', $purchaseRequestId)
                ->first();

            if ($payment !== null) {
                // The same attempt never silently becomes another package or Stripe mode.
                if ($payment->package_id !== $packageId || $payment->livemode !== StripeConfig::livemode()) {
                    throw CheckoutRejected::ended();
                }

                return $payment;
            }

            $package = CreditPackage::query()->whereKey($packageId)->where('is_active', true)->first();

            if ($package === null) {
                throw ValidationException::withMessages(['package_id' => 'This package is no longer available.']);
            }

            return Payment::query()->create([
                'user_id' => $owner->getKey(),
                'package_id' => $package->id,
                'package_snapshot' => $package->only(['name', 'credits', 'price_cents', 'currency']),
                'credits' => $package->credits,
                'amount_cents' => $package->price_cents,
                'currency' => $package->currency,
                'purchase_request_id' => $purchaseRequestId,
                'livemode' => StripeConfig::livemode(),
                // Set before Stripe is asked, so a retry sends exactly the same request.
                'expires_at' => now()->addMinutes(config('billing.session_minutes') + config('billing.session_margin_minutes')),
            ]);
        });
    }

    private function checkoutUrl(Payment $payment): string
    {
        $payment->refresh();

        if ($payment->status === PaymentStatus::Paid) {
            throw CheckoutRejected::alreadyComplete();
        }

        if ($payment->status === PaymentStatus::Failed) {
            throw CheckoutRejected::ended();
        }

        $sessionId = $payment->stripe_session_id;

        try {
            $session = $sessionId === null
                ? $this->stripe->create($payment)
                : $this->stripe->find($sessionId);
        } catch (ApiErrorException $exception) {
            $this->log($payment, $exception);

            // The SDK's RateLimitException is also an InvalidRequestException, hence the status.
            $refused = $exception instanceof InvalidRequestException
                && in_array($exception->getHttpStatus(), [400, 404], true);

            // Anything else says nothing about the session: the payment stays Pending.
            if (! $refused) {
                throw CheckoutRejected::stripeUnavailable();
            }

            // Refused for good: this attempt has no session, so nobody can pay for it.
            if ($sessionId === null) {
                $this->whilePendingWithoutSession($payment, ['status' => PaymentStatus::Failed]);
            }

            throw CheckoutRejected::ended();
        }

        if ($sessionId === null && ! $this->whilePendingWithoutSession($payment, ['stripe_session_id' => $session->id])) {
            // Ended meanwhile; without its URL the new session can't be paid.
            throw CheckoutRejected::ended();
        }

        if ($session->status === Session::STATUS_COMPLETE) {
            throw CheckoutRejected::alreadyComplete();
        }

        if ($session->status !== Session::STATUS_OPEN || blank($session->url)) {
            throw CheckoutRejected::ended();
        }

        return (string) $session->url;
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private function whilePendingWithoutSession(Payment $payment, array $values): bool
    {
        return Payment::query()
            ->whereKey($payment->id)
            ->where('status', PaymentStatus::Pending)
            ->whereNull('stripe_session_id')
            ->update($values) === 1;
    }

    /** Stripe's own message is left out: it can quote part of a key. */
    private function log(Payment $payment, ApiErrorException $exception): void
    {
        Log::error('Stripe checkout request failed', [
            'payment_id' => $payment->id,
            'exception' => $exception::class,
            'http_status' => $exception->getHttpStatus(),
            'stripe_code' => $exception->getStripeCode(),
            'stripe_request_id' => $exception->getRequestId(),
        ]);
    }
}
