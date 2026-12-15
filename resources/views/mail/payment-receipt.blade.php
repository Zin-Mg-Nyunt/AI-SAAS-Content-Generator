{{-- Payment receipt (HLD B3.2): every value is the payment's own snapshot. --}}
<x-mail::message>
# Thank you for your purchase

{{ $credits }} credits were added to your account.

<x-mail::table>
| | |
|:--|--:|
| Package | {{ $package }} |
| Credits | {{ $credits }} |
| Amount | {{ $amount }} |
| Date | {{ $paidAt }} |
| Payment number | {{ $paymentNumber }} |
</x-mail::table>

@if ($isTestPayment)
<x-mail::panel>
This was a test payment. No real money was charged.
</x-mail::panel>
@endif

<x-mail::button :url="$billingUrl">
View your credits
</x-mail::button>

Thanks,<br>
{{ $salutation }}
</x-mail::message>
