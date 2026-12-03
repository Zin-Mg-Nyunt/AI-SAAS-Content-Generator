<?php

namespace App\Dev\Mock;

use Illuminate\Http\Request;

/**
 * Props for the Credit & Billing preview (shape: BillingPageProps in
 * resources/js/types/pages/billing.ts). Nothing talks to Stripe (D-017).
 *
 * The payment return (`?checkout=success|cancel`, HLD U5a) is acted out with
 * the session: a success return starts a mock payment that stays Pending for
 * a few seconds and is then Paid, the way a verified webhook would confirm it
 * (B3.2); the page's status checks are partial reloads. `?state=` previews
 * checkout-success, checkout-slow (Pending for longer than the waiting
 * limit) and checkout-cancel (design User_Application_Page PDF 2, p1–p5).
 * Preview-only.
 */
final class MockBillingPage
{
    public const array STATES = ['default', 'checkout-success', 'checkout-slow', 'checkout-cancel'];

    public const int PER_PAGE = 20;

    /** How long the mock payment stays Pending before the "webhook" confirms it. */
    public const int CONFIRM_AFTER_SECONDS = 6;

    private const string SESSION_CHECKOUT = 'dev_preview.checkout';

    /** Types the user can filter by; a confirmed-cancel charge counts as a generation. */
    private const array TYPE_FILTERS = [
        'purchase' => ['purchase'],
        'generation' => ['generation', 'generation_cancelled'],
        'signup_bonus' => ['signup_bonus'],
        'admin_adjustment' => ['admin_adjustment'],
    ];

    /**
     * @return array{props: array<string, mixed>, credits: array{available: int}|null}
     */
    public static function page(Request $request, ?array $personaCredits): array
    {
        $state = in_array($request->query('state'), self::STATES, true) ? (string) $request->query('state') : 'default';
        $checkoutQuery = match ($state) {
            'checkout-success', 'checkout-slow' => 'success',
            'checkout-cancel' => 'cancel',
            default => is_string($request->query('checkout')) ? (string) $request->query('checkout') : null,
        };

        $packages = MockBilling::packages();
        // An unverified account has no signup bonus yet: nothing in the wallet or history.
        $emptyWallet = ($personaCredits['available'] ?? 0) === 0;
        $balance = $emptyWallet ? ['balance' => 0, 'reserved' => 0, 'available' => 0] : MockBilling::balance();
        $totalPurchased = $emptyWallet ? 0 : 50;
        $rows = $emptyWallet ? [] : MockBilling::userTransactions();
        $checkout = null;

        if ($checkoutQuery === 'cancel') {
            $checkout = ['status' => 'cancelled'];
        }

        if ($checkoutQuery === 'success') {
            $payment = self::returnedPayment($request, $packages, $state === 'checkout-slow');
            $checkout = $payment;

            if ($payment['status'] === 'paid') {
                $balance['balance'] += $payment['credits'];
                $balance['available'] += $payment['credits'];
                $totalPurchased += $payment['credits'];
            }

            array_unshift($rows, self::paymentRow($payment, $balance['balance']));
        }

        $filters = self::filters($request);
        $matching = array_values(array_filter($rows, fn (array $row): bool => self::matches($row, $filters)));

        return [
            'props' => [
                'balance' => $balance,
                'totalPurchased' => $totalPurchased,
                'packages' => $packages,
                'selectedPackageId' => self::selectedPackage($request, $packages, $checkout),
                'transactions' => MockPaginator::paginate($matching, $request, self::PER_PAGE),
                'filters' => $filters,
                'checkout' => $checkout,
            ],
            'credits' => $personaCredits === null ? null : ['available' => $balance['available']],
        ];
    }

    /**
     * The payment the user returned from Stripe with. Stage D: the user's most
     * recent payment (the success URL carries the Checkout Session id).
     *
     * @param  list<array<string, mixed>>  $packages
     * @return array<string, mixed>
     */
    private static function returnedPayment(Request $request, array $packages, bool $slow): array
    {
        $packageId = (int) $request->query('package', '2');
        $package = collect($packages)->firstWhere('id', $packageId) ?? $packages[1];
        $attempt = (string) $request->query('attempt', $slow ? 'slow' : 'preview');
        $stored = $request->session()->get(self::SESSION_CHECKOUT);

        if (! is_array($stored) || $stored['attempt'] !== $attempt || $stored['package_id'] !== $package['id']) {
            // A slow return has been waiting for 5 minutes already (past the 3-minute limit).
            $stored = ['attempt' => $attempt, 'package_id' => $package['id'], 'started_at' => now()->getTimestamp() - ($slow ? 300 : 0)];
            $request->session()->put(self::SESSION_CHECKOUT, $stored);
        }

        $paid = ! $slow && now()->getTimestamp() - $stored['started_at'] >= self::CONFIRM_AFTER_SECONDS;

        return [
            'status' => $paid ? 'paid' : 'pending',
            'package_name' => $package['name'],
            'credits' => $package['credits'],
            'amount_cents' => $package['price_cents'],
            'currency' => 'usd',
            'created_at' => gmdate('Y-m-d\TH:i:s\Z', $stored['started_at']),
        ];
    }

    /**
     * @param  array<string, mixed>  $payment
     * @return array<string, mixed>
     */
    private static function paymentRow(array $payment, int $balanceAfter): array
    {
        $paid = $payment['status'] === 'paid';

        return [
            'key' => $paid ? 'ledger:preview' : 'payment:preview',
            'created_at' => $payment['created_at'],
            'type' => 'purchase',
            'description' => "{$payment['package_name']} · {$payment['credits']} credits",
            'credits' => $paid ? $payment['credits'] : 0,
            'balance_after' => $paid ? $balanceAfter : null,
            'amount_cents' => $payment['amount_cents'],
            'currency' => 'usd',
            'payment_status' => $payment['status'],
            'content_id' => null,
            'content_deleted' => false,
        ];
    }

    /**
     * `?package=` highlights an active package (HLD U5); after a return from
     * Stripe the bought package stays selected (design p2–p5).
     *
     * @param  list<array<string, mixed>>  $packages
     * @param  array<string, mixed>|null  $checkout
     */
    private static function selectedPackage(Request $request, array $packages, ?array $checkout): ?int
    {
        $requested = (int) $request->query('package', $checkout !== null ? '2' : '0');

        return collect($packages)->contains('id', $requested) ? $requested : null;
    }

    /**
     * @return array{type: ?string, from: ?string, to: ?string}
     */
    private static function filters(Request $request): array
    {
        $type = $request->query('type');
        $date = fn (string $key): ?string => is_string($request->query($key)) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $request->query($key)) === 1
            ? (string) $request->query($key)
            : null;

        return [
            'type' => is_string($type) && array_key_exists($type, self::TYPE_FILTERS) ? $type : null,
            'from' => $date('from'),
            'to' => $date('to'),
        ];
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  array{type: ?string, from: ?string, to: ?string}  $filters
     */
    private static function matches(array $row, array $filters): bool
    {
        if ($filters['type'] !== null && ! in_array($row['type'], self::TYPE_FILTERS[$filters['type']], true)) {
            return false;
        }

        $day = substr($row['created_at'], 0, 10);

        if ($filters['from'] !== null && $day < $filters['from']) {
            return false;
        }

        return $filters['to'] === null || $day <= $filters['to'];
    }
}
