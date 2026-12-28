<?php

use App\Models\User;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    $this->withoutVite();
    config(['outbound.key' => null, 'outbound.url' => null]);
    $this->operator = User::factory()->create(['workspace_role' => 'warehouse']);
    $this->scan = ['date' => '26122026', 'action' => 'add', 'items' => [['shop' => 0, 'code' => 'SPXTEST0001', 'folder' => 'SHOPEE.SS']]];
});

test('workspace separates finance and warehouse routes and actions', function () {
    $this->get('/workspace')->assertRedirect('/login');
    $this->postJson('/outbound/sync', $this->scan)->assertUnauthorized();
    $this->actingAs($this->operator)->get('/workspace')->assertSee('Buka Outbound')->assertDontSee('Buka Finance');
    $this->get('/dashboard')->assertForbidden();
    $this->get('/staff/payroll')->assertForbidden();
    $this->get('/outbound/scanner')->assertOk()->assertSee('data-page="scanner"', false);
    $this->actingAs(User::factory()->create())->get('/workspace')->assertSee('Buka Finance')->assertDontSee('Buka Outbound');
    $this->postJson('/outbound/sync', $this->scan)->assertForbidden();
    $this->get('/outbound/reports/2026-12')->assertForbidden();
    $this->postJson('/outbound/import', [])->assertForbidden();
});

test('pending accounts wait for an explicit grant', function () {
    $user = User::factory()->create(['workspace_role' => 'pending']);
    $this->actingAs($user)->get('/workspace')->assertSee('belum punya akses');
    $this->get('/outbound/dashboard')->assertForbidden();
    $this->get('/dashboard')->assertForbidden();
    $this->artisan('workspace:role', ['email' => $user->email, 'role' => 'owner'])->assertSuccessful();
    $this->actingAs($user->refresh())->get('/workspace')->assertSee('Buka Finance')->assertSee('Buka Outbound');
});

test('shared scans reject duplicate codes across stores and limit undo to the operator', function () {
    $this->actingAs($this->operator);
    $this->postJson('/outbound/sync', $this->scan)->assertOk()->assertJsonPath('result.0', 'ok');
    $this->postJson('/outbound/sync', $this->scan)->assertJsonPath('result.0', 'exists');
    $other = $this->scan;
    $other['items'][0]['shop'] = 2;
    $this->postJson('/outbound/sync', $other)->assertJsonPath('result.0', 'other');
    $undo = ['action' => 'undo'] + $this->scan;
    $this->actingAs(User::factory()->create(['workspace_role' => 'super_admin']))->postJson('/outbound/sync', $undo)->assertForbidden();
    $this->actingAs($this->operator)->postJson('/outbound/sync', $undo)->assertJsonCount(0, 'data.0.scan');
    $this->postJson('/outbound/sync', ['date' => '31112026'] + $this->scan)->assertUnprocessable();
});

test('closing accepts scans after an import and reports unique matches', function () {
    $this->actingAs($this->operator);
    $import = ['date' => '26122026', 'shop' => 0, 'codes' => ['SPXTEST0001', 'SPXTEST0001', 'SPXTEST0002']];
    $this->postJson('/outbound/import', $import)->assertJsonCount(2, 'data.0.online');
    $this->postJson('/outbound/sync', $this->scan)->assertJsonPath('data.0.imported', true);
    $csv = $this->get('/outbound/reports/2026-12')->assertOk()->streamedContent();
    expect($csv)->toContain('2026-12-26,SS,1,2,1,1,0');
    $this->postJson('/outbound/import', ['codes' => []] + $import)->assertJsonCount(0, 'data.0.online');
});

test('server passes only validated fields to Sheets and keeps the key private', function () {
    $url = 'https://script.google.com/macros/s/mock/exec';
    config(['outbound.key' => 'test-secret', 'outbound.url' => $url]);
    Http::fake([$url => Http::sequence()->push(['ok' => true, 'data' => array_fill(0, 4, ['scan' => [], 'online' => ['TEST01']]), 'result' => []])->push(['error' => 'Tab belum ada'])]);
    $this->actingAs($this->operator)->get('/outbound/dashboard')->assertDontSee('test-secret');
    $this->postJson('/outbound/sync', ['date' => '26122026', 'action' => 'read', 'extra' => 'skip'])->assertJsonPath('data.0.online.0', 'TEST01')->assertDontSee('test-secret');
    Http::assertSent(fn ($request) => $request['key'] === 'test-secret' && ! isset($request['extra']));
    $this->postJson('/outbound/sync', $this->scan)->assertUnprocessable();
});

test('changing sources cannot overwrite scans already recorded that day', function () {
    $this->actingAs($this->operator)->postJson('/outbound/sync', $this->scan)->assertOk();
    Http::fake();
    config(['outbound.key' => 'test-secret', 'outbound.url' => 'https://script.google.com/macros/s/mock/exec']);
    $this->postJson('/outbound/sync', ['date' => '26122026', 'action' => 'read'])->assertUnprocessable();
    Http::assertNothingSent();
});

test('monitors read committed scans while another device waits for a write lock', function () {
    $this->actingAs($this->operator)->postJson('/outbound/sync', $this->scan)->assertOk();
    $lock = \Illuminate\Support\Facades\Cache::lock('outbound:2026-12-26', 70);
    expect($lock->get())->toBeTrue();
    $other = User::factory()->create(['workspace_role' => 'warehouse']);
    try {
        $this->actingAs($other)->postJson('/outbound/sync', $this->scan)
            ->assertStatus(409)->assertHeader('Retry-After', '1')->assertJsonPath('code', 'sync_busy');
        $this->postJson('/outbound/sync', ['date' => '26122026', 'action' => 'read', 'monitor' => true])
            ->assertOk()->assertJsonPath('data.0.scan.0', 'SPXTEST0001')->assertJsonCount(1, 'data.0.times');
    } finally {
        $lock->release();
    }
    $this->postJson('/outbound/sync', $this->scan)->assertJsonPath('result.0', 'exists')->assertJsonCount(1, 'data.0.scan');
    $next = $this->scan;
    $next['items'][0]['code'] = 'SPXTEST0002';
    $this->postJson('/outbound/sync', $next)->assertJsonPath('result.0', 'ok')->assertJsonCount(2, 'data.0.scan');
});

test('monitor polling reuses recent Sheets data and manual refresh bypasses the snapshot', function () {
    $url = 'https://script.google.com/macros/s/mock/exec';
    config(['outbound.key' => 'test-secret', 'outbound.url' => $url]);
    Http::fake([$url => Http::response(['ok' => true, 'data' => array_fill(0, 4, ['scan' => [], 'online' => ['TEST01']]), 'result' => []])]);
    $read = ['date' => '26122026', 'action' => 'read'];
    $monitor = $read + ['monitor' => true];
    $this->actingAs($this->operator)->postJson('/outbound/sync', $monitor)->assertOk();
    $this->postJson('/outbound/sync', $monitor)->assertJsonPath('data.0.online.0', 'TEST01');
    Http::assertSentCount(1);
    Http::assertSent(fn ($request) => ! isset($request['monitor']));
    $this->postJson('/outbound/sync', $read)->assertOk();
    Http::assertSentCount(2);
    $this->travel(46)->seconds();
    $this->postJson('/outbound/sync', $monitor)->assertOk();
    Http::assertSentCount(3);
});
