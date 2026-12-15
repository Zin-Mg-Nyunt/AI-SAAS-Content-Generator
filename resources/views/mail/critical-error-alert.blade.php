{{-- Critical error alert (HLD C7.5, G-27): redacted record only, never user content or secrets. --}}
<x-mail::message>
# {{ $isFollowUp ? 'A critical error is still happening' : 'A critical error happened' }}

**{{ $error->message }}**

<x-mail::table>
| | |
|:--|:--|
| Category | {{ $error->category }} |
| Times seen | {{ $error->count }} |
| First seen | {{ $error->first_seen->format('j M Y, H:i') }} ({{ $timezone }}) |
| Last seen | {{ $error->last_seen->format('j M Y, H:i') }} ({{ $timezone }}) |
@foreach ($error->context ?? [] as $key => $value)
| {{ str_replace('_', ' ', $key) }} | {{ $value }} |
@endforeach
</x-mail::table>

Details are in the admin area under Activity Logs, in the System Errors tab. If it keeps happening, you get at most one email about it every {{ $cooldown }} minutes.

Thanks,<br>
{{ $salutation }}
</x-mail::message>
