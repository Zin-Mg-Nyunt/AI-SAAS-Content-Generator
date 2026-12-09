<?php

use App\Domain\Identity\Actions\RevokeUserSessions;
use App\Models\User;
use Illuminate\Support\Facades\DB;

test('ends the user sessions, keeps the excepted one and other users, and replaces the remember token', function () {
    $user = User::factory()->create(['remember_token' => 'old-remember-token']);
    $other = User::factory()->create(['remember_token' => 'other-token']);
    DB::table('sessions')->insert([
        ['id' => 'keep', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()],
        ['id' => 'end', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()],
        ['id' => 'foreign', 'user_id' => $other->id, 'payload' => '', 'last_activity' => time()],
    ]);

    $ended = app(RevokeUserSessions::class)->handle($user, 'keep');

    expect($ended)->toBe(1)
        ->and(DB::table('sessions')->pluck('id')->sort()->values()->all())->toBe(['foreign', 'keep'])
        ->and($user->refresh()->remember_token)->not->toBe('old-remember-token')->not->toBeNull()
        ->and($other->refresh()->remember_token)->toBe('other-token');
});

test('a password reset also stops a remember-me cookie from logging back in', function () {
    $user = User::factory()->create(['remember_token' => 'old-remember-token']);

    app(RevokeUserSessions::class)->handle($user);

    expect($user->refresh()->remember_token)->not->toBe('old-remember-token');
});
