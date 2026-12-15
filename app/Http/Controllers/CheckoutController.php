<?php

namespace App\Http\Controllers;

use App\Domain\Billing\Actions\StartCheckout;
use App\Domain\Billing\Exceptions\CheckoutRejected;
use App\Http\Requests\CheckoutRequest;
use Illuminate\Http\JsonResponse;

class CheckoutController extends Controller
{
    /**
     * 200 `{checkout_url}`, the same one for a repeated purchase_request_id; otherwise
     * `{code, message}`: 409 `purchase_complete` or `purchase_ended`, 423 `maintenance`,
     * 502 `stripe_unavailable`, 503 `payments_unavailable`; also 403, 422, 429.
     */
    public function __invoke(CheckoutRequest $request, StartCheckout $checkout): JsonResponse
    {
        try {
            $url = $checkout->handle(
                $request->user(),
                $request->integer('package_id'),
                strtolower($request->string('purchase_request_id')->toString()),
            );
        } catch (CheckoutRejected $rejected) {
            return response()->json($rejected->body(), $rejected->status);
        }

        return response()->json(['checkout_url' => $url]);
    }
}
