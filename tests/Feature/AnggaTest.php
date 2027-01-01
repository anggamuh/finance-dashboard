<?php

use App\Models\User;
use Illuminate\Support\Facades\DB;

it('restricts the angga workspace to one additional role without changing office access', function () {
    $me = User::factory()->create();
    $other = User::factory()->create();
    $other->forceFill(['workspace_role' => 'super_admin'])->save();
    $before = $me->workspace_role;
    $this->getJson('/angga')->assertUnauthorized();
    $this->actingAs($other)->get('/angga')->assertForbidden();
    $this->artisan('workspace:role', ['email' => $me->email, 'role' => 'angga'])->assertSuccessful();
    $this->artisan('workspace:role', ['email' => $other->email, 'role' => 'angga'])->assertFailed();
    expect($me->fresh()->workspace_role)->toBe($before);
    $this->actingAs($me)->get('/angga')->assertOk()->assertSee('NEXUS');
    $data = json_encode(['wallets' => [['s' => 'PersonalCash', 'v' => 1]], 'log' => [], 'rules' => [], 'goals' => [], 'budget' => []]);
    $body = ['data' => $data, 'revision' => 0];
    $this->postJson('/angga/sync', $body)->assertOk()->assertJson(['revision' => 1]);
    $this->postJson('/angga/sync', $body)->assertConflict();
    $body['revision'] = 1;
    $this->postJson('/angga/sync', $body)->assertOk();
    $this->postJson('/angga/sync', $body)->assertConflict();
    expect(DB::table('personal_ledgers')->value('payload'))->not->toContain('PersonalCash');
    $this->get('/angga')->assertOk()->assertSee('PersonalCash');
    $this->actingAs($other)->get('/angga')->assertForbidden();
    $this->postJson('/angga/sync', $body)->assertForbidden();
});
