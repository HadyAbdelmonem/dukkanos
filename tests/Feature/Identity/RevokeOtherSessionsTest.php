<?php

use App\Modules\Identity\Models\User;
use Illuminate\Auth\SessionGuard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

use function Pest\Laravel\assertDatabaseHas;
use function Pest\Laravel\assertDatabaseMissing;
use function Pest\Laravel\post;
use function Pest\Laravel\withCookie;

uses(RefreshDatabase::class);

// Revoke-all-other-sessions (Settings/rest Batch A). Same database
// session driver setup as SessionManagementTest; helper names are
// distinct so both files can run in one suite.

beforeEach(function (): void {
    config(['session.driver' => 'database']);
});

function loginForRevokeOthers(User $user): string
{
    post('/login', ['email' => $user->email, 'password' => 'secret123'])
        ->assertRedirect('/businesses');

    $id = DB::table('sessions')->where('user_id', $user->id)->value('id');

    expect($id)->not->toBeNull();

    return $id;
}

function seedSessionForRevokeOthers(User $user, string $id): void
{
    DB::table('sessions')->insert([
        'id' => $id,
        'user_id' => $user->id,
        'ip_address' => '203.0.113.9',
        'user_agent' => 'OtherDevice/1.0',
        'payload' => base64_encode(serialize([
            'login_web_'.sha1(SessionGuard::class) => $user->id,
        ])),
        'last_activity' => now()->subHour()->timestamp,
    ]);
}

it('revokes every other session and keeps the current one', function (): void {
    $user = createUser(['password' => Hash::make('secret123')]);
    $currentId = loginForRevokeOthers($user);
    withCookie(config('session.cookie'), $currentId);

    $otherId = Str::random(40);
    $thirdId = Str::random(40);
    seedSessionForRevokeOthers($user, $otherId);
    seedSessionForRevokeOthers($user, $thirdId);

    // Another user's session must survive untouched.
    $stranger = createUser();
    $strangerId = Str::random(40);
    seedSessionForRevokeOthers($stranger, $strangerId);

    post('/sessions/revoke-others')->assertSessionHas('success');

    assertDatabaseHas('sessions', ['id' => $currentId]);
    assertDatabaseMissing('sessions', ['id' => $otherId]);
    assertDatabaseMissing('sessions', ['id' => $thirdId]);
    assertDatabaseHas('sessions', ['id' => $strangerId]);
    assertDatabaseHas('audit_logs', [
        'action' => 'auth.other_sessions_revoked',
        'user_id' => $user->id,
    ]);
});

it('revoking others with no other sessions is a no-op success', function (): void {
    $user = createUser(['password' => Hash::make('secret123')]);
    $currentId = loginForRevokeOthers($user);
    withCookie(config('session.cookie'), $currentId);

    post('/sessions/revoke-others')->assertSessionHas('success');

    assertDatabaseHas('sessions', ['id' => $currentId]);
    assertDatabaseMissing('audit_logs', [
        'action' => 'auth.other_sessions_revoked',
        'user_id' => $user->id,
    ]);
});
