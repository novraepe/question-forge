<?php

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

test('email password recovery endpoints are disabled', function () {
    Notification::fake();

    $user = User::factory()->create();

    $this->get('/forgot-password')->assertNotFound();
    $this->get('/reset-password/example-token')->assertNotFound();

    $this->post('/forgot-password', ['email' => $user->email])->assertNotFound();
    $this->post('/reset-password', ['email' => $user->email, 'token' => 'example-token'])->assertNotFound();

    Notification::assertNothingSent();
});

test('an application operator can reset a password without email and revoke database sessions', function () {
    Notification::fake();
    config(['session.driver' => 'database']);

    $user = User::factory()->create();
    $rememberToken = $user->getRememberToken();
    $userSession = Str::random(40);
    $guestSession = Str::random(40);

    DB::table('sessions')->insert([
        ['id' => $userSession, 'user_id' => $user->id, 'payload' => '', 'last_activity' => now()->timestamp],
        ['id' => $guestSession, 'user_id' => null, 'payload' => '', 'last_activity' => now()->timestamp],
    ]);

    $this->artisan('questionforge:user:reset-password', ['email' => strtoupper($user->email)])
        ->expectsQuestion('Kata sandi baru', 'replacement-test-password')
        ->expectsQuestion('Ulangi kata sandi baru', 'replacement-test-password')
        ->assertSuccessful();

    $user->refresh();
    expect(Hash::check('replacement-test-password', $user->password))->toBeTrue()
        ->and(Hash::check('password', $user->password))->toBeFalse()
        ->and($user->getRememberToken())->not->toBe($rememberToken);
    $this->assertDatabaseMissing('sessions', ['id' => $userSession]);
    $this->assertDatabaseHas('sessions', ['id' => $guestSession]);
    Notification::assertNothingSent();
});

test('a password reset requires matching hidden inputs and an existing account', function () {
    $user = User::factory()->create();
    $previousHash = $user->password;

    $this->artisan('questionforge:user:reset-password', ['email' => $user->email])
        ->expectsQuestion('Kata sandi baru', 'replacement-test-password')
        ->expectsQuestion('Ulangi kata sandi baru', 'mismatched-test-password')
        ->assertFailed();

    $this->artisan('questionforge:user:reset-password', ['email' => 'missing@example.test'])
        ->assertFailed();

    expect($user->refresh()->password)->toBe($previousHash);
});

test('account creation requires interactive password entry', function () {
    $this->artisan('questionforge:user:create', [
        'name' => 'Example user',
        'email' => 'new@example.test',
        '--no-interaction' => true,
    ])
        ->expectsOutput('Jalankan perintah ini melalui terminal interaktif untuk memasukkan kata sandi.')
        ->assertFailed();

    $this->assertDatabaseMissing('users', ['email' => 'new@example.test']);
});
