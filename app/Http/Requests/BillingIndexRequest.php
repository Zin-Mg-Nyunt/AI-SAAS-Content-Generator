<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The address bar of Credit & Billing: transaction filters, `?package=` and the return from
 * Stripe. An invalid value is ignored instead of redirecting.
 */
class BillingIndexRequest extends FormRequest
{
    private const array TYPES = ['purchase', 'generation', 'signup_bonus', 'admin_adjustment'];

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [];
    }

    /**
     * @return array{type: ?string, from: ?string, to: ?string}
     */
    public function filters(): array
    {
        $type = $this->query('type');

        return [
            'type' => in_array($type, self::TYPES, true) ? $type : null,
            'from' => $this->day('from'),
            'to' => $this->day('to'),
        ];
    }

    /**
     * The visitor's UTC offset (`?tz=` in minutes), because the date filters are their calendar
     * days (D-030). An offset, not a zone name: browsers use names PHP may not know, such as
     * "Asia/Rangoon".
     */
    public function timezone(): string
    {
        $minutes = filter_var($this->query('tz'), FILTER_VALIDATE_INT, ['options' => ['min_range' => -840, 'max_range' => 840]]);

        if ($minutes === false) {
            return 'UTC';
        }

        return sprintf('%s%02d:%02d', $minutes < 0 ? '-' : '+', intdiv(abs($minutes), 60), abs($minutes) % 60);
    }

    public function packageId(): ?int
    {
        return $this->id('package');
    }

    public function paymentId(): ?int
    {
        return $this->id('payment');
    }

    /** `success` or `cancel` on the way back from Stripe. */
    public function checkoutReturn(): ?string
    {
        $return = $this->query('checkout');

        return in_array($return, ['success', 'cancel'], true) ? $return : null;
    }

    private function id(string $key): ?int
    {
        $value = $this->query($key);

        return is_string($value) && preg_match('/^\d{1,18}$/D', $value) === 1 ? (int) $value : null;
    }

    private function day(string $key): ?string
    {
        $day = $this->query($key);

        return is_string($day)
            && preg_match('/^\d{4}-\d{2}-\d{2}$/D', $day) === 1
            && checkdate((int) substr($day, 5, 2), (int) substr($day, 8, 2), (int) substr($day, 0, 4)) ? $day : null;
    }
}
