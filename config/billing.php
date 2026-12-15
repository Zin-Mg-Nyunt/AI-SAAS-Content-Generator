<?php

return [

    // Checkout requests per minute per user (HLD B3.3 A). [Starting value]
    'checkouts_per_minute' => 5,

    // How long a Checkout Session stays open (HLD B3.3 D). Stripe's minimum is 30 minutes.
    // [Starting value]
    'session_minutes' => 30,

    // Added to the above: Stripe counts its 30 minutes from when the request reaches it, so a
    // slow or retried request would otherwise be refused.
    'session_margin_minutes' => 2,

    // payments:reconcile leaves a payment alone until this long after its session closed (B3.3 D).
    'reconcile_grace_minutes' => 5,

    // Below the browser's 10 s limit (HLD C6.1), so the user always gets an answer.
    'stripe_timeout_seconds' => 8,

];
