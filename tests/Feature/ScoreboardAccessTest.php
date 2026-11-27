<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Scoreboard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ScoreboardAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_can_view_overlays_but_cannot_change_state_or_manage_users(): void
    {
        $this->get('/standings')->assertOk();
        $this->get('/round/1')->assertOk();
        $this->getJson('/api/state')->assertOk();
        $this->putJson('/api/state', Scoreboard::defaults())->assertUnauthorized();
        $this->postJson('/api/reset', ['what' => 'all'])->assertUnauthorized();
        $this->get('/dashboard/users')->assertRedirect('/login');
        $this->postJson('/dashboard/users', [])->assertUnauthorized();
    }

    public function test_staff_can_change_scores_but_cannot_access_user_management(): void
    {
        $user = User::factory()->create(['role' => 'staff', 'active' => true]);
        $this->actingAs($user)->get('/admin')->assertOk();
        $this->get('/dashboard')->assertForbidden();
        $this->get('/dashboard/users')->assertForbidden();
        $this->post('/dashboard/users', [])->assertForbidden();
        $state = $this->getJson('/api/state')->json('state');
        $state['teams'][0]['name'] = 'SCHOOL A';
        $this->putJson('/api/state', $state)->assertOk()->assertJsonPath('state.teams.0.name', 'SCHOOL A');
    }

    public function test_admin_can_manage_accounts_but_cannot_remove_own_admin_access(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'active' => true]);
        $this->actingAs($admin)->get('/dashboard/users')->assertOk();
        $this->post('/dashboard/users', ['name' => 'Staff', 'username' => 'staff1', 'role' => 'staff', 'password' => 'longpassword123', 'password_confirmation' => 'longpassword123'])->assertRedirect();
        $this->assertDatabaseHas('users', ['username' => 'staff1', 'role' => 'staff', 'active' => 1]);
        $this->put('/dashboard/users/'.$admin->id, ['name' => $admin->name, 'username' => $admin->username, 'role' => 'staff', 'active' => 1])->assertStatus(422);
        $this->delete('/dashboard/users/'.$admin->id)->assertStatus(422);
    }

    public function test_disabled_user_loses_access_and_cannot_sign_in(): void
    {
        $user = User::factory()->create(['role' => 'staff', 'active' => false, 'password' => 'valid-password-123']);
        $this->actingAs($user)->get('/admin')->assertRedirect('/login');
        $this->post('/login', ['username' => $user->username, 'password' => 'valid-password-123'])->assertSessionHasErrors('username');
        $this->assertGuest();
    }

    public function test_login_uses_username_and_redirects_admin_to_dashboard(): void
    {
        $user = User::factory()->create(['username' => 'ADMIN', 'role' => 'admin', 'active' => true, 'password' => '123456']);
        $this->post('/login', ['username' => 'ADMIN', 'password' => '123456'])->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($user);
    }

    public function test_stale_edits_are_rejected_without_losing_the_first_edit(): void
    {
        $user = User::factory()->create(['role' => 'staff', 'active' => true]);
        $this->actingAs($user);
        $old = $this->getJson('/api/state')->json('state');
        $new = $old;
        $new['teams'][0]['name'] = 'FIRST';
        $this->putJson('/api/state', $new)->assertOk();
        $old['teams'][0]['name'] = 'SECOND';
        $this->putJson('/api/state', $old)->assertStatus(409);
        $this->getJson('/api/state')->assertJsonPath('state.teams.0.name', 'FIRST');
    }

    public function test_completed_matches_are_counted_and_incomplete_matches_are_not(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'staff', 'active' => true]));
        $state = $this->getJson('/api/state')->json('state');
        $state['rounds'] = [['label' => 'M1', 'matches' => [['a' => 1, 'b' => 2, 'bo' => 3, 'sa' => 2, 'sb' => 1, 'games' => []], ['a' => 3, 'b' => 4, 'bo' => 3, 'sa' => 1, 'sb' => 0, 'games' => []]]]];
        $this->putJson('/api/state', $state)->assertOk()->assertJsonPath('table.0.pts', 3)->assertJsonPath('table.0.gd', 1)->assertJsonPath('table.2.match', 0);
    }

    public function test_staff_can_reset_scores_and_export_the_overlay(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'staff', 'active' => true]));
        $state = $this->getJson('/api/state')->json('state');
        $state['rounds'] = [['label' => 'M1', 'matches' => [['a' => 1, 'b' => 2, 'bo' => 3, 'sa' => 2, 'sb' => 0, 'games' => [['w' => 'a', 't' => 500]]]]]];
        $saved = $this->putJson('/api/state', $state)->assertOk()->json('state');
        $reset = $this->postJson('/api/reset', ['what' => 'results', '_revision' => $saved['_revision']])->assertOk();
        $reset->assertJsonPath('state.rounds.0.matches.0.sa', null)->assertJsonPath('state.rounds.0.matches.0.games.0.t', null);
        $this->get('/api/export/standings')->assertOk()->assertSee('saved-overlay', false);
    }

    public function test_logo_upload_requires_authentication_and_a_current_revision(): void
    {
        Storage::fake('public');
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+k4YkAAAAASUVORK5CYII=');
        $this->call('POST', '/api/logo/1', [], [], [], ['CONTENT_TYPE' => 'image/png', 'HTTP_ACCEPT' => 'application/json'], $png)->assertUnauthorized();
        $this->actingAs(User::factory()->create(['role' => 'staff', 'active' => true]));
        $revision = $this->getJson('/api/state')->json('state._revision');
        $this->call('POST', '/api/logo/1', [], [], [], ['CONTENT_TYPE' => 'image/png', 'HTTP_ACCEPT' => 'application/json', 'HTTP_X_SCOREBOARD_REVISION' => $revision], $png)->assertOk()->assertJsonStructure(['logo', 'revision']);
        $this->call('DELETE', '/api/logo/1', [], [], [], ['HTTP_ACCEPT' => 'application/json', 'HTTP_X_SCOREBOARD_REVISION' => $revision])->assertStatus(409);
    }

    public function test_staff_can_export_a_png_when_a_supported_browser_is_available(): void
    {
        $browser = (getenv('ProgramFiles') ?: 'C:\\Program Files').'\\Google\\Chrome\\Application\\chrome.exe';
        if (PHP_OS_FAMILY !== 'Windows' || ! is_file($browser) || ! function_exists('proc_open')) {
            $this->markTestSkipped('Chrome is unavailable on this test machine');
        }
        config(['scoreboard.browser' => $browser]);
        $this->actingAs(User::factory()->create(['role' => 'staff', 'active' => true]));
        $response = $this->get('/api/export/standings.png')->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->assertSame("\x89PNG\r\n\x1a\n", substr($response->getContent(), 0, 8));
    }
}
