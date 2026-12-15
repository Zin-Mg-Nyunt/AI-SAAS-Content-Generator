<?php

/*
|--------------------------------------------------------------------------
| Local UI Preview Routes (Stage A, D-010 / D-012)
|--------------------------------------------------------------------------
|
| Loaded from bootstrap/app.php only when the environment is local,
| PREVIEW_UI_ENABLED is true and this file exists (D-015); it is listed in
| .preview-only-paths, so production artifacts do not contain it. Pages
| receive mock props from app/Dev/Mock; nothing here touches the database.
|
*/

use App\Dev\Http\PreviewPersona;
use App\Dev\Mock\MockAdminCatalog;
use App\Dev\Mock\MockAdminDashboard;
use App\Dev\Mock\MockAdminMessages;
use App\Dev\Mock\MockAdminProviders;
use App\Dev\Mock\MockAdminRecords;
use App\Dev\Mock\MockAdminSettings;
use App\Dev\Mock\MockAdminUsers;
use App\Dev\Mock\MockAuth;
use App\Dev\Mock\MockBillingPage;
use App\Dev\Mock\MockContent;
use App\Dev\Mock\MockContentHistory;
use App\Dev\Mock\MockDashboard;
use App\Dev\Mock\MockEmails;
use App\Dev\Mock\MockGenerate;
use App\Dev\Mock\MockLanding;
use App\Dev\Mock\MockMailBranding;
use App\Dev\Mock\MockPersonas;
use App\Dev\Mock\MockSettingsPage;
use App\Dev\Mock\MockTones;
use App\Notifications\MailBranding;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::middleware(PreviewPersona::class)
    ->prefix('dev/ui')
    ->name('dev.ui.')
    ->group(function () {
        Route::inertia('/', 'dev/Index')->name('index');
        Route::inertia('components', 'dev/Components')->name('tools.components');
        Route::inertia('admin/components', 'dev/admin/Components')->name('tools.admin.components');

        // Emails: every email the app sends, rendered with mock data (nothing is sent).
        Route::get('emails', function () {
            $links = collect(MockEmails::EMAILS)
                ->map(fn (string $label, string $slug): string => '<li><a href="'.e(url("dev/ui/emails/{$slug}")).'">'.e($label).'</a></li>')
                ->implode('');

            return response('<!doctype html><meta charset="utf-8"><title>Email previews</title><body style="font-family:system-ui;padding:24px"><h1>Email previews</h1><ul>'.$links.'</ul></body>');
        })->name('tools.emails');

        Route::get('emails/{email}', function (string $email) {
            app()->instance(MailBranding::class, app(MockMailBranding::class));

            return response(MockEmails::render($email) ?? abort(404));
        })->name('tools.email');

        // A1 · Landing page (HLD A4) → real path "/".
        Route::get('landing', fn (Request $request) => Inertia::render('public/Landing', MockLanding::page(
            (string) $request->query('state', 'default'),
            (bool) $request->attributes->get(PreviewPersona::ATTRIBUTE_MAINTENANCE, false),
        )))->name('screen.landing');

        // A2 · Authentication (HLD A5, A3 P2–P2e) → real path "/auth".
        Route::get('auth', function (Request $request) {
            $page = MockAuth::page(
                $request->query('state') === null ? null : (string) $request->query('state'),
                $request->query('mode') === null ? null : (string) $request->query('mode'),
                (bool) $request->attributes->get(PreviewPersona::ATTRIBUTE_MAINTENANCE, false),
                $request->query('intended') === null ? null : (string) $request->query('intended'),
            );

            $props = $page['errors'] === [] ? $page['props'] : [...$page['props'], 'errors' => $page['errors']];
            $response = Inertia::render('public/Auth', $props);

            return $page['toast'] === null ? $response : $response->flash('toast', $page['toast']);
        })->name('screen.auth');

        // A3 · User dashboard (HLD A6 U1) → real path "/dashboard".
        Route::get('dashboard', function (Request $request) {
            $page = MockDashboard::page((string) $request->query('state', 'default'));

            if ($page['persona'] !== null) {
                Inertia::share('auth', ['user' => MockPersonas::user($page['persona'])]);
            }

            // The top-bar chip shows the same number as the Available Credits card.
            Inertia::share('credits', ['available' => $page['props']['stats']['available_credits']]);
            Inertia::share('generationTracking', $page['tracking']);

            $response = Inertia::render('user/Dashboard', $page['props']);

            return $page['flash'] === [] ? $response : $response->flash($page['flash']);
        })->name('screen.dashboard');

        // A4 · My Tones (HLD A6 U4) → real path "/tones".
        Route::get('tones', fn (Request $request) => Inertia::render(
            'user/Tones',
            MockTones::props((string) $request->query('state', 'default')),
        ))->name('screen.tones');

        // A4 · Settings (HLD A6 U6) → real path "/settings"; ?tab= is preview-only (D-020).
        Route::get('settings', function (Request $request) {
            $page = MockSettingsPage::page(
                (string) $request->query('state', 'default'),
                (string) $request->query('tab', 'profile'),
                (string) $request->query('as', 'user'),
            );

            if ($page['user'] !== null) {
                Inertia::share('auth', ['user' => $page['user']]);
            }

            $props = $page['errors'] === [] ? $page['props'] : [...$page['props'], 'errors' => $page['errors']];

            return Inertia::render('user/Settings', $props);
        })->name('screen.settings');

        // A5 · Generate (HLD A6 U2) → real path "/generate".
        Route::get('generate', function (Request $request) {
            $state = (string) $request->query('state', 'default');
            $props = MockGenerate::props($state, $request->query('template') ? (string) $request->query('template') : null);

            $tracking = MockGenerate::tracking($state);

            // Stage D shares this on every page (HLD C6.3); the preview only here and on the dashboard.
            Inertia::share('generationTracking', $tracking);

            // A running generation reserves the cost (shell chip shows balance minus reserved).
            if ($tracking['active'] !== null) {
                Inertia::share('credits', ['available' => 36]);
            }

            return Inertia::render('user/Generate', $props);
        })->name('screen.generate');

        // A6 · Content History (HLD A6 U3) → real path "/content".
        Route::get('content', fn (Request $request) => Inertia::render(
            'user/ContentHistory',
            MockContentHistory::props($request),
        ))->name('screen.content');

        // A6 · Content Detail / Editor (HLD A6 U3a) → real path "/content/{id}".
        // Unknown ids give 404, like a non-owner in Stage D (B4.1).
        Route::get('content/{id}', function (string $id) {
            $content = MockContent::find($id);

            abort_if($content === null, 404);

            return Inertia::render('user/ContentDetail', ['content' => $content]);
        })->name('screen.content.show');

        // A7 · Credit & Billing (HLD A6 U5, U5a) → real path "/billing" (?package=, ?checkout=).
        Route::get('billing', function (Request $request) {
            $page = MockBillingPage::page($request, MockPersonas::credits((string) $request->attributes->get(PreviewPersona::ATTRIBUTE_PERSONA, MockPersonas::DEFAULT)));

            // The shell chip shows the same number as the Available Credits card.
            if ($page['credits'] !== null) {
                Inertia::share('credits', $page['credits']);
            }

            return Inertia::render('user/Billing', $page['props']);
        })->name('screen.billing');

        // A8 · Admin Dashboard and Contact Messages (HLD A7) → real paths "/admin", "/admin/messages".
        // Admin screens are shown as the admin persona without changing the stored one.
        Route::get('admin', function (Request $request) {
            Inertia::share('auth', ['user' => MockPersonas::user('admin')]);

            return Inertia::render('admin/Dashboard', MockAdminDashboard::props($request));
        })->name('screen.admin');

        Route::get('admin/messages', function (Request $request) {
            Inertia::share('auth', ['user' => MockPersonas::user('admin')]);

            return Inertia::render('admin/Messages', MockAdminMessages::props($request));
        })->name('screen.admin.messages');

        // A9 · Admin Users and User Detail (HLD A7, B5.3–B5.4) → real paths "/admin/users", "/admin/users/{id}".
        Route::get('admin/users', function (Request $request) {
            Inertia::share('auth', ['user' => MockPersonas::user('admin')]);

            return Inertia::render('admin/Users', MockAdminUsers::listProps($request));
        })->name('screen.admin.users');

        Route::get('admin/users/{id}', function (Request $request, string $id) {
            Inertia::share('auth', ['user' => MockPersonas::user('admin')]);

            $props = MockAdminUsers::detailProps($request, (int) $id);

            abort_if($props === null, 404);

            return Inertia::render('admin/UserDetail', $props);
        })->name('screen.admin.users.show');

        // A10 · Admin Templates, Tones and Credit Packages (HLD A7, B5.1–B5.2).
        Route::get('admin/templates', function (Request $request) {
            Inertia::share('auth', ['user' => MockPersonas::user('admin')]);

            return Inertia::render('admin/Templates', MockAdminCatalog::templatesProps($request));
        })->name('screen.admin.templates');

        Route::get('admin/tones', function (Request $request) {
            Inertia::share('auth', ['user' => MockPersonas::user('admin')]);

            return Inertia::render('admin/Tones', MockAdminCatalog::tonesProps($request));
        })->name('screen.admin.tones');

        Route::get('admin/packages', function (Request $request) {
            Inertia::share('auth', ['user' => MockPersonas::user('admin')]);

            return Inertia::render('admin/Packages', MockAdminCatalog::packagesProps($request));
        })->name('screen.admin.packages');

        // A11 · Admin Transactions, AI Providers and Activity Logs (HLD A7, B5.5).
        Route::get('admin/transactions', function (Request $request) {
            Inertia::share('auth', ['user' => MockPersonas::user('admin')]);

            return Inertia::render('admin/Transactions', MockAdminRecords::transactionsProps($request));
        })->name('screen.admin.transactions');

        Route::get('admin/providers', function (Request $request) {
            Inertia::share('auth', ['user' => MockPersonas::user('admin')]);

            return Inertia::render('admin/Providers', MockAdminProviders::props($request));
        })->name('screen.admin.providers');

        Route::get('admin/activity-logs', function (Request $request) {
            Inertia::share('auth', ['user' => MockPersonas::user('admin')]);

            return Inertia::render('admin/ActivityLogs', MockAdminRecords::logsProps($request));
        })->name('screen.admin.activity-logs');

        // A12 · Admin Settings (HLD A7, B5.7) → real path "/admin/settings"; ?tab= is preview-only.
        Route::get('admin/settings', function (Request $request) {
            Inertia::share('auth', ['user' => MockPersonas::user('admin')]);

            return Inertia::render('admin/Settings', MockAdminSettings::props(
                $request,
                (bool) $request->attributes->get(PreviewPersona::ATTRIBUTE_MAINTENANCE, false),
            ));
        })->name('screen.admin.settings');

        // UI phases A1–A12 add one route per screen, named `screen.*` and mirroring
        // the real path (e.g. 'generate' => /generate), with props from app/Dev/Mock.
        // PreviewRoutes::map() turns them into the preview-mode navigation map.
    });
