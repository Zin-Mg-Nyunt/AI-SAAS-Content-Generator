<?php

return [

    // Minutes between two alert emails for the same critical error (HLD C7.5, G-27). Repeats in
    // between only raise the counter. [Starting value]
    'cooldown_minutes' => 60,

    // Refused Stripe webhook signatures in a row, with no valid one in between, before it counts as
    // critical (HLD C7.5 sets no number). [Starting value]
    'webhook_signature_failures' => 5,

];
