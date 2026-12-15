<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Admin\PublicSiteSettings;
use App\Domain\Admin\SettingsRepository;
use App\Domain\Admin\UpdateSiteSettings;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\CreditSettingsRequest;
use App\Http\Requests\Admin\EmailSettingsRequest;
use App\Http\Requests\Admin\GeneralSettingsRequest;
use App\Http\Requests\Admin\MaintenanceSettingsRequest;
use App\Http\Requests\Admin\TestEmailRequest;
use App\Mail\SettingsTestMail;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Admin → Settings (HLD A7 row 9, B5.7): General, Registration, Credits, Email and Maintenance.
 * Each tab saves on its own and answers JSON; the page reloads its props afterwards. Every change
 * is audited by UpdateSiteSettings. SMTP server settings are not here (D-037).
 */
class SettingsController extends Controller
{
    private const array TABS = ['general', 'registration', 'credits', 'email', 'maintenance'];

    public function __construct(private UpdateSiteSettings $update) {}

    public function show(Request $request, SettingsRepository $settings, PublicSiteSettings $site): Response
    {
        $tab = (string) $request->query('tab', 'general');
        $public = $site->toArray();
        $email = $settings->group('email');

        return Inertia::render('admin/Settings', [
            'tab' => in_array($tab, self::TABS, true) ? $tab : 'general',
            'settings' => [
                'general' => [
                    'site_name' => $public['site_name'],
                    'description' => $public['description'],
                    'logo_url' => $public['logo_url'],
                    'favicon_url' => $public['favicon_url'],
                    'support_email' => $public['support_email'],
                    // An empty PHP array would reach the page as a list, not an object.
                    'social_links' => (object) $public['social_links'],
                ],
                'registration' => ['enabled' => $public['registration_enabled']],
                'credits' => [
                    'signup_bonus' => $public['signup_bonus'],
                    'generation_cost' => (int) $settings->group('credits')['generation_cost'],
                ],
                'email' => [
                    'from_name' => (string) $email['from_name'],
                    'from_address' => (string) $email['from_address'],
                ],
                'maintenance' => $public['maintenance'],
            ],
            'test_recipient' => (string) $request->user()?->email,
        ]);
    }

    public function updateGeneral(GeneralSettingsRequest $request): JsonResponse
    {
        $this->update->general($this->admin($request), $request->fields(), $request->images());

        return response()->json(['message' => 'General settings saved.']);
    }

    public function updateRegistration(Request $request): JsonResponse
    {
        $enabled = (bool) $request->validate(['enabled' => ['required', 'boolean']])['enabled'];
        $this->update->registration($this->admin($request), $enabled);

        return response()->json(['message' => $enabled ? 'Registration opened.' : 'Registration closed.']);
    }

    public function updateCredits(CreditSettingsRequest $request): JsonResponse
    {
        $this->update->credits($this->admin($request), $request->integer('signup_bonus'), $request->integer('generation_cost'));

        return response()->json(['message' => 'Credit settings saved.']);
    }

    public function updateEmail(EmailSettingsRequest $request): JsonResponse
    {
        $this->update->email($this->admin($request), trim($request->string('from_name')->value()), trim($request->string('from_address')->value()));

        return response()->json(['message' => 'Email settings saved.']);
    }

    public function updateMaintenance(MaintenanceSettingsRequest $request, SettingsRepository $settings): JsonResponse
    {
        $enabled = $request->boolean('enabled');
        $message = trim($request->string('message')->value());

        // Turning it off with an empty box keeps the stored message for next time.
        $this->update->maintenance($this->admin($request), $enabled, $message !== '' ? $message : (string) $settings->group('maintenance')['message']);

        return response()->json(['message' => $enabled ? 'Maintenance settings saved. Mode is on.' : 'Maintenance settings saved. Mode is off.']);
    }

    /** One queued email with the saved sender (D-037); the address is not stored anywhere. */
    public function sendTestEmail(TestEmailRequest $request): JsonResponse
    {
        $recipient = trim($request->string('recipient')->value());
        Mail::to($recipient)->queue(new SettingsTestMail);

        return response()->json(['message' => "Test email queued for {$recipient}. It uses the saved sender."]);
    }

    private function admin(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
