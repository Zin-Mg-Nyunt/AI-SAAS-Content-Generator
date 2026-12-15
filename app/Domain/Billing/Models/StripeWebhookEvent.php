<?php

namespace App\Domain\Billing\Models;

use Illuminate\Database\Eloquent\Model;

/** A handled Stripe event; its unique id makes a second delivery do nothing (HLD B3.3 B). */
class StripeWebhookEvent extends Model
{
    public $timestamps = false;

    protected $fillable = ['stripe_event_id', 'type', 'livemode'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['livemode' => 'boolean', 'processed_at' => 'datetime'];
    }
}
