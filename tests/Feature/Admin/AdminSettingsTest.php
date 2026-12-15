<?php

use App\Domain\Admin\ActivityLabels;
use App\Domain\Admin\Models\AdminActivityLog;
use App\Domain\Admin\Models\Setting;
use App\Domain\Admin\SettingsRepository;
use App\Mail\SettingsTestMail;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Storage::fake('public');
    $this->admin = User::factory()->superAdmin()->create();
});

/** A real upload (its type is read from the content, not the name) of the given bytes. */
function upload(string $name, string $content): UploadedFile
{
    $path = tempnam(sys_get_temp_dir(), 'upload');
    file_put_contents($path, $content);
    register_shutdown_function(fn () => @unlink($path));

    return new UploadedFile($path, $name, null, null, true);
}

/** A valid PNG of the given size, written by hand because GD isn't installed everywhere. */
function pngFile(string $name, int $width, int $height): UploadedFile
{
    $chunk = fn (string $type, string $data): string => pack('N', strlen($data)).$type.$data.pack('N', crc32($type.$data));
    $rows = str_repeat("\0".str_repeat("\0\0\0", $width), $height);
    $png = "\x89PNG\r\n\x1a\n"
        .$chunk('IHDR', pack('NNCCCCC', $width, $height, 8, 2, 0, 0, 0))
        .$chunk('IDAT', gzcompress($rows))
        .$chunk('IEND', '');

    return upload($name, $png);
}

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function generalFields(array $overrides = []): array
{
    return [
        'site_name' => ' Wordcraft ',
        'description' => 'Writing help.',
        'support_email' => 'support@wordcraft.example',
        'social' => ['facebook' => 'https://facebook.com/wordcraft', 'x' => ''],
        ...$overrides,
    ];
}

function savedGeneral(): array
{
    return Setting::query()->findOrFail('general')->value;
}

/** @return array<string, mixed> */
function lastAudit(): array
{
    $log = AdminActivityLog::query()->latest('id')->firstOrFail();

    return ['action' => $log->action, 'target_type' => $log->target_type, 'target_id' => $log->target_id, 'before' => $log->before, 'after' => $log->after];
}

test('only the superadmin opens and saves settings', function () {
    $this->get(route('admin.settings.show'))->assertRedirect();
    $this->actingAs(User::factory()->create())->get(route('admin.settings.show'))->assertForbidden();
    $this->actingAs(User::factory()->create())->putJson(route('admin.settings.credits'), ['signup_bonus' => 5, 'generation_cost' => 2])->assertForbidden();

    expect(Setting::query()->count())->toBe(0);
});

test('the page shows every tab with the stored values', function (string $tab, string $expected) {
    app(SettingsRepository::class)->update('credits', ['signup_bonus' => 7, 'generation_cost' => 3]);

    $this->actingAs($this->admin)->get(route('admin.settings.show', ['tab' => $tab]))
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/Settings')
            ->where('tab', $expected)
            ->where('settings.credits', ['signup_bonus' => 7, 'generation_cost' => 3])
            ->where('settings.registration.enabled', true)
            ->where('settings.email', ['from_name' => '', 'from_address' => ''])
            ->where('settings.maintenance.enabled', false)
            ->where('settings.general.site_name', config('app.name'))
            ->where('test_recipient', $this->admin->email));
})->with([['general', 'general'], ['email', 'email'], ['maintenance', 'maintenance'], ['nonsense', 'general']]);

test('General saves the text, keeps only filled social links and writes one audit entry', function () {
    $this->actingAs($this->admin)->post(route('admin.settings.general'), generalFields(), ['Accept' => 'application/json'])
        ->assertOk()->assertJsonPath('message', 'General settings saved.');

    expect(savedGeneral())->toMatchArray([
        'site_name' => 'Wordcraft',
        'description' => 'Writing help.',
        'support_email' => 'support@wordcraft.example',
        'social_links' => ['facebook' => 'https://facebook.com/wordcraft'],
    ]);
    expect(lastAudit())->toMatchArray(['action' => 'settings.general_updated', 'target_type' => 'settings', 'target_id' => null])
        ->and(lastAudit()['after']['site_name'])->toBe('Wordcraft')
        ->and(lastAudit()['before']['site_name'])->toBe(config('app.name'));
    expect(app(SettingsRepository::class)->group('general')['site_name'])->toBe('Wordcraft');
});

test('a save that changes nothing writes no audit entry', function () {
    $post = fn () => $this->actingAs($this->admin)->post(route('admin.settings.general'), generalFields(), ['Accept' => 'application/json'])->assertOk();

    $post();
    $post();

    expect(AdminActivityLog::query()->count())->toBe(1);
});

test('General refuses bad values', function (array $override, string $field) {
    $this->actingAs($this->admin)->post(route('admin.settings.general'), generalFields($override), ['Accept' => 'application/json'])
        ->assertJsonValidationErrors($field);

    expect(Setting::query()->count())->toBe(0);
})->with([
    'no name' => [['site_name' => ' '], 'site_name'],
    'long description' => [['description' => str_repeat('a', 301)], 'description'],
    'bad support email' => [['support_email' => 'nope'], 'support_email'],
    'http link' => [['social' => ['youtube' => 'http://youtube.com/x']], 'social.youtube'],
    'script link' => [['social' => ['tiktok' => 'javascript:alert(1)']], 'social.tiktok'],
]);

test('a logo and a favicon are stored, replaced and removed together with their files', function () {
    $disk = Storage::disk('public');
    $post = fn (array $extra) => $this->actingAs($this->admin)->post(route('admin.settings.general'), generalFields($extra), ['Accept' => 'application/json']);

    $post(['logo' => pngFile('logo.png', 256, 256), 'favicon' => pngFile('favicon.png', 32, 32)])->assertOk();
    $first = savedGeneral();
    expect($first['logo_path'])->toStartWith('branding/')
        ->and($first['favicon_path'])->toStartWith('branding/');
    $disk->assertExists([$first['logo_path'], $first['favicon_path']]);

    $post(['logo' => pngFile('new.png', 300, 300)])->assertOk();
    $second = savedGeneral();
    expect($second['logo_path'])->not->toBe($first['logo_path'])
        ->and($second['favicon_path'])->toBe($first['favicon_path']);
    $disk->assertMissing($first['logo_path']);
    $disk->assertExists([$second['logo_path'], $first['favicon_path']]);

    $post(['remove_logo' => '1', 'remove_favicon' => '1'])->assertOk();
    expect(savedGeneral())->toMatchArray(['logo_path' => null, 'favicon_path' => null]);
    $disk->assertMissing([$second['logo_path'], $first['favicon_path']]);
});

test('images that are the wrong type, too small or too large are refused and nothing is stored', function (string $field, Closure $file) {
    $this->actingAs($this->admin)->post(route('admin.settings.general'), generalFields([$field => $file()]), ['Accept' => 'application/json'])
        ->assertJsonValidationErrors($field);

    expect(Setting::query()->count())->toBe(0)->and(Storage::disk('public')->allFiles())->toBe([]);
})->with([
    'svg logo' => ['logo', fn () => upload('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg" width="300" height="300"><script>alert(1)</script></svg>')],
    'svg renamed to png' => ['logo', fn () => upload('logo.png', '<svg xmlns="http://www.w3.org/2000/svg" width="300" height="300"/>')],
    'text renamed to png' => ['logo', fn () => upload('logo.png', 'not an image')],
    'small logo' => ['logo', fn () => pngFile('logo.png', 255, 256)],
    'large logo' => ['logo', fn () => upload('logo.png', file_get_contents(pngFile('big.png', 256, 256)->getRealPath()).str_repeat('0', 2 * 1024 * 1024))],
    'small favicon' => ['favicon', fn () => pngFile('favicon.png', 31, 32)],
    'jpg favicon' => ['favicon', fn () => upload('favicon.jpg', "\xFF\xD8\xFF\xE0".str_repeat("\0", 64))],
]);

test('Registration closes and opens, audited', function () {
    $this->actingAs($this->admin)->putJson(route('admin.settings.registration'), ['enabled' => false])
        ->assertOk()->assertJsonPath('message', 'Registration closed.');

    expect(app(SettingsRepository::class)->group('registration')['enabled'])->toBeFalse()
        ->and(lastAudit())->toMatchArray(['action' => 'settings.registration_updated', 'before' => ['enabled' => true], 'after' => ['enabled' => false]]);

    $this->actingAs($this->admin)->putJson(route('admin.settings.registration'), ['enabled' => 'maybe'])->assertJsonValidationErrors('enabled');
});

test('Credits saves whole numbers: bonus from 0, cost from 1', function () {
    $this->actingAs($this->admin)->putJson(route('admin.settings.credits'), ['signup_bonus' => '0', 'generation_cost' => '2'])->assertOk();

    expect(app(SettingsRepository::class)->group('credits'))->toBe(['signup_bonus' => 0, 'generation_cost' => 2])
        ->and(lastAudit())->toMatchArray(['action' => 'settings.credits_updated', 'before' => ['signup_bonus' => 20, 'generation_cost' => 1]]);
});

test('Credits refuses other values', function (array $fields, string $field) {
    $this->actingAs($this->admin)->putJson(route('admin.settings.credits'), ['signup_bonus' => 20, 'generation_cost' => 1, ...$fields])
        ->assertJsonValidationErrors($field);

    expect(Setting::query()->count())->toBe(0);
})->with([
    'negative bonus' => [['signup_bonus' => -1], 'signup_bonus'],
    'free generation' => [['generation_cost' => 0], 'generation_cost'],
    'fraction' => [['generation_cost' => 1.5], 'generation_cost'],
    'text' => [['signup_bonus' => 'ten'], 'signup_bonus'],
    'too many' => [['signup_bonus' => 1_000_001], 'signup_bonus'],
]);

test('Email saves the sender, which then appears on outgoing mail', function () {
    $send = function (): string {
        Mail::raw('Hello', fn ($message) => $message->to('someone@example.com'));
        $from = Mail::mailer()->getSymfonyTransport()->messages()->last()->getOriginalMessage()->getFrom()[0];

        return $from->getName().' <'.$from->getAddress().'>';
    };

    expect($send())->not->toContain('Wordcraft <');

    $this->actingAs($this->admin)->putJson(route('admin.settings.email'), ['from_name' => ' Wordcraft ', 'from_address' => 'no-reply@wordcraft.example'])
        ->assertOk();

    expect($send())->toBe('Wordcraft <no-reply@wordcraft.example>')
        ->and(lastAudit())->toMatchArray(['action' => 'settings.email_updated'])
        ->and(lastAudit()['after'])->toBe(['from_name' => 'Wordcraft', 'from_address' => 'no-reply@wordcraft.example']);
});

test('Email refuses an empty or unsafe sender', function (array $fields, string $field) {
    $this->actingAs($this->admin)->putJson(route('admin.settings.email'), ['from_name' => 'Wordcraft', 'from_address' => 'no-reply@wordcraft.example', ...$fields])
        ->assertJsonValidationErrors($field);
})->with([
    'no name' => [['from_name' => ''], 'from_name'],
    'line break' => [['from_name' => "Word\r\nBcc: x@y.z"], 'from_name'],
    'brackets' => [['from_name' => 'A <b@c.d>'], 'from_name'],
    'bad address' => [['from_address' => 'nope'], 'from_address'],
]);

test('Send test email queues one email and stores nothing', function () {
    Mail::fake();

    $this->actingAs($this->admin)->postJson(route('admin.settings.email.test'), ['recipient' => 'me@example.com'])
        ->assertOk()->assertJsonPath('message', 'Test email queued for me@example.com. It uses the saved sender.');

    Mail::assertQueued(SettingsTestMail::class, fn (SettingsTestMail $mail) => $mail->hasTo('me@example.com'));
    expect(AdminActivityLog::query()->count())->toBe(0);

    $this->actingAs($this->admin)->postJson(route('admin.settings.email.test'), ['recipient' => 'nope'])->assertJsonValidationErrors('recipient');
});

test('the test email renders with the site branding', function () {
    app(SettingsRepository::class)->update('general', ['site_name' => 'Wordcraft']);

    $mail = new SettingsTestMail;

    expect($mail->envelope()->subject)->toBe('Test email from Wordcraft');
    $mail->assertSeeInHtml('Your email settings work')->assertSeeInHtml('The Wordcraft team');
});

test('Maintenance needs a message while on, keeps the old one when off and empty, and is audited', function () {
    $save = fn (array $fields) => $this->actingAs($this->admin)->putJson(route('admin.settings.maintenance'), $fields);

    $save(['enabled' => true, 'message' => ' '])->assertJsonValidationErrors('message');
    $save(['enabled' => true, 'message' => str_repeat('a', 301)])->assertJsonValidationErrors('message');

    $save(['enabled' => true, 'message' => ' Back at 14:00. '])->assertOk()->assertJsonPath('message', 'Maintenance settings saved. Mode is on.');
    expect(app(SettingsRepository::class)->group('maintenance'))->toBe(['enabled' => true, 'message' => 'Back at 14:00.'])
        ->and(lastAudit())->toMatchArray(['action' => 'settings.maintenance_updated'])
        ->and(lastAudit()['before']['enabled'])->toBeFalse();

    $save(['enabled' => false, 'message' => ''])->assertOk();
    expect(app(SettingsRepository::class)->group('maintenance'))->toBe(['enabled' => false, 'message' => 'Back at 14:00.']);
});

test('the website name and logo are shared with every page and the favicon goes into the head', function () {
    $this->actingAs($this->admin)->post(route('admin.settings.general'), generalFields(['logo' => pngFile('logo.png', 256, 256), 'favicon' => pngFile('favicon.png', 32, 32)]), ['Accept' => 'application/json'])->assertOk();
    $general = savedGeneral();

    $this->actingAs(User::factory()->create())->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('name', 'Wordcraft')
            ->where('logoUrl', Storage::disk('public')->url($general['logo_path'])));

    $this->get(route('home'))
        ->assertSee('<link rel="icon" href="'.Storage::disk('public')->url($general['favicon_path']).'">', false)
        ->assertSee('<meta name="site-name" content="Wordcraft">', false);
});

test('settings entries read as Site settings in the activity labels', function () {
    $this->actingAs($this->admin)->putJson(route('admin.settings.credits'), ['signup_bonus' => 5, 'generation_cost' => 1])->assertOk();

    $labels = app(ActivityLabels::class)->for(AdminActivityLog::query()->get());

    expect($labels)->toBe([AdminActivityLog::query()->sole()->id => 'Site settings']);
});
