@inject('brand', 'App\Notifications\MailBranding')
<x-mail::layout>
    {{-- Header --}}
    <x-slot:header>
        <x-mail::header :url="config('app.url')">
            {{ $brand->siteName() }}
        </x-mail::header>
    </x-slot:header>

    {{-- Body --}}
    {{ $slot }}

    {{-- Subcopy --}}
    @isset($subcopy)
        <x-slot:subcopy>
            <x-mail::subcopy>
                {{ $subcopy }}
            </x-mail::subcopy>
        </x-slot:subcopy>
    @endisset

    {{-- Footer --}}
    <x-slot:footer>
        <x-mail::footer>
            @if ($brand->supportEmail())
                Questions? Write to {{ $brand->supportEmail() }}.
            @endif
            © {{ date('Y') }} {{ $brand->siteName() }}. All rights reserved.
        </x-mail::footer>
    </x-slot:footer>
</x-mail::layout>
