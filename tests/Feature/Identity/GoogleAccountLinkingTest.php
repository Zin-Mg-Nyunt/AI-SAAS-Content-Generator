<?php

use App\Domain\Identity\Actions\UnlinkGoogleAccount;
use App\Domain\Identity\GoogleIntent;
use App\Domain\Identity\Models\SocialAccount;
use App\Http\Controllers\Auth\GoogleLoginController;
use App\Http\Controllers\Settings\GoogleAccountController;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\InvalidStateException;
use Laravel\Socialite\Two\User as GoogleUser;

function googleReturns(string $googleId, string $email = 'other@gmail.com'): void
{
    Socialite::fake('google', GoogleUser::fake(['id' => $googleId, 'email' => $email]));
}

function googleLinkedUser(array $attributes = [], string $googleId = 'google-old'): User
{
    $user = User::factory()->create($attributes);
    SocialAccount::factory()->for($user)->create(['provider' => 'google', 'provider_user_id' => $googleId]);

    return $user;
}

function googleOnlyUser(): User
{
    return googleLinkedUser(['password' => null]);
}

/** Runs the Settings re-authentication round trip with the given Google account. */
function reauthenticateWithGoogle(object $test, string $googleId): void
{
    $test->get(route('google.reauthenticate'));
    googleReturns($googleId);
    $test->get(route('auth.google.callback'));
}

describe('unlinking with a password', function () {
    test('needs the current password, then unlinks and the password still signs in', function () {
        $user = googleLinkedUser();

        $this->actingAs($user)
            ->delete(route('google.unlink'), ['current_password' => 'password'])
            ->assertRedirect(GoogleAccountController::SETTINGS_URL)
            ->assertSessionHas('status', 'google-unlinked');

        expect($user->socialAccounts()->count())->toBe(0);

        $this->post(route('logout'));
        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password']);
        $this->assertAuthenticatedAs($user);
    });

    test('a wrong current password keeps the link', function () {
        $user = googleLinkedUser();

        $this->actingAs($user)
            ->delete(route('google.unlink'), ['current_password' => 'wrong-password'])
            ->assertSessionHasErrors('current_password');

        expect($user->socialAccounts()->count())->toBe(1);
    });

    test('without a linked Google account is refused', function () {
        $this->actingAs(User::factory()->create())
            ->delete(route('google.unlink'), ['current_password' => 'password'])
            ->assertSessionHasErrors('google');
    });
});

describe('unlinking a Google-only account', function () {
    test('needs a fresh Google sign-in first', function () {
        $user = googleOnlyUser();

        $this->actingAs($user)
            ->delete(route('google.unlink'), ['password' => 'new-long-password', 'password_confirmation' => 'new-long-password'])
            ->assertSessionHasErrors(['google' => 'Sign in with Google again before unlinking.']);

        expect($user->fresh()->password)->toBeNull()
            ->and($user->socialAccounts()->count())->toBe(1);
    });

    test('the re-authentication asks Google for a fresh login', function () {
        $this->actingAs(googleOnlyUser())
            ->get(route('google.reauthenticate'))
            ->assertRedirectContains('prompt=login');
    });

    test('saves the new password and unlinks after re-authenticating with the linked Google account', function () {
        $user = googleOnlyUser();
        $this->actingAs($user);
        reauthenticateWithGoogle($this, 'google-old');

        $this->delete(route('google.unlink'), ['password' => 'new-long-password', 'password_confirmation' => 'new-long-password'])
            ->assertSessionHas('status', 'google-unlinked');

        $user->refresh();
        expect(Hash::check('new-long-password', $user->password))->toBeTrue()
            ->and($user->socialAccounts()->count())->toBe(0);

        $this->post(route('logout'));
        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'new-long-password']);
        $this->assertAuthenticatedAs($user);
    });

    test('re-authenticating with a different Google account is refused', function () {
        $user = googleOnlyUser();
        $this->actingAs($user);

        $this->get(route('google.reauthenticate'));
        googleReturns('google-someone-else');
        $this->get(route('auth.google.callback'))
            ->assertSessionHasErrors(['google' => 'That is not the Google account linked to this account.']);

        $this->delete(route('google.unlink'), ['password' => 'new-long-password', 'password_confirmation' => 'new-long-password'])
            ->assertSessionHasErrors('google');
        expect($user->socialAccounts()->count())->toBe(1);
    });

    test('the re-authentication counts for 5 minutes only', function () {
        $user = googleOnlyUser();
        $this->actingAs($user);
        reauthenticateWithGoogle($this, 'google-old');

        $this->travel(GoogleIntent::MAX_AGE_MINUTES + 1)->minutes();

        $this->delete(route('google.unlink'), ['password' => 'new-long-password', 'password_confirmation' => 'new-long-password'])
            ->assertSessionHasErrors('google');
        expect($user->socialAccounts()->count())->toBe(1);
    });

    test('an invalid new password keeps the link and saves no password', function () {
        $user = googleOnlyUser();
        $this->actingAs($user);
        reauthenticateWithGoogle($this, 'google-old');

        $this->delete(route('google.unlink'), ['password' => 'short', 'password_confirmation' => 'different'])
            ->assertSessionHasErrors('password');

        expect($user->fresh()->password)->toBeNull()
            ->and($user->socialAccounts()->count())->toBe(1);
    });

    test('a failing unlink rolls back the new password and keeps the link', function () {
        $user = googleOnlyUser();
        $someoneElsesAccount = googleLinkedUser([], 'google-other')->socialAccounts()->sole();

        expect(fn () => app(UnlinkGoogleAccount::class)->handle($user, $someoneElsesAccount, 'new-long-password'))
            ->toThrow(ValidationException::class);

        expect($user->fresh()->password)->toBeNull()
            ->and($user->socialAccounts()->count())->toBe(1)
            ->and(SocialAccount::query()->whereKey($someoneElsesAccount->id)->exists())->toBeTrue();
    });
});

describe('connecting a Google account', function () {
    test('needs the password confirmed first', function () {
        $this->actingAs(User::factory()->create())
            ->get(route('google.connect'))
            ->assertRedirect(route('password.confirm'));
    });

    test('links a different Google account after an unlink', function () {
        $user = googleLinkedUser();
        $this->actingAs($user)->delete(route('google.unlink'), ['current_password' => 'password']);

        $this->withSession(['auth.password_confirmed_at' => time()])
            ->get(route('google.connect'))
            ->assertRedirect();
        googleReturns('google-new', 'new@gmail.com');
        $this->get(route('auth.google.callback'))->assertSessionHas('status', 'google-linked');

        expect($user->socialAccounts()->sole())
            ->provider_user_id->toBe('google-new')
            ->email->toBe('new@gmail.com');
    });

    test('is refused while a Google account is already linked', function () {
        $user = googleLinkedUser();

        $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()])
            ->get(route('google.connect'))
            ->assertSessionHasErrors(['google' => 'Unlink the current Google account first.']);
    });

    test('is refused for a Google account linked to someone else', function () {
        googleLinkedUser([], 'google-taken');
        $user = User::factory()->create();

        $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()])->get(route('google.connect'));
        googleReturns('google-taken');
        $this->get(route('auth.google.callback'))
            ->assertSessionHasErrors(['google' => 'This Google account is already linked to an account.']);

        expect($user->socialAccounts()->count())->toBe(0);
    });

    test('a failed Google round trip links nothing', function () {
        $user = User::factory()->create();
        $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()])->get(route('google.connect'));
        Socialite::fake('google', fn () => throw new InvalidStateException);

        $this->get(route('auth.google.callback'))
            ->assertSessionHasErrors(['google' => GoogleLoginController::FAILED_MESSAGE]);

        expect($user->socialAccounts()->count())->toBe(0);
    });
});

test('a signed-in user reaching the callback without a Settings round trip is sent home', function () {
    $user = User::factory()->create();
    googleReturns('google-new');

    $this->actingAs($user)->get(route('auth.google.callback'))->assertRedirect(config('fortify.home'));

    expect(SocialAccount::query()->count())->toBe(0);
});
