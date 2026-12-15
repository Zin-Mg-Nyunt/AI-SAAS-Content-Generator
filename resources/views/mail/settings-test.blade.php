{{-- Settings test email (HLD D-037): no user data, only the site's own branding. --}}
<x-mail::message>
# Your email settings work

This is a test email sent from Settings → Email. If you can read it, the mail server and the sender name and address you saved are set up correctly.

Thanks,<br>
{{ $salutation }}
</x-mail::message>
