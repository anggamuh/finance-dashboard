<?php

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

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
    $lock = Cache::lock('outbound:2026-12-26', 70);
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

test('two phones receive durable tickets even while the Sheets lock is taken', function () {
    $a = $this->scan + ['tickets' => [(string) Str::uuid()]];
    $b = $this->scan + ['tickets' => [(string) Str::uuid()]];
    $b['items'][0]['code'] = 'SPXTEST0002';
    $second = User::factory()->create(['workspace_role' => 'warehouse']);
    $lock = Cache::lock('outbound:2026-12-26', 70);
    $lock->get();
    try {
        $this->actingAs($this->operator)->postJson('/outbound/sync', $a)->assertOk()->assertJsonPath('result.0', 'queued');
        $this->postJson('/outbound/sync', $a)->assertJsonPath('result.0', 'queued');
        $this->actingAs($second)->postJson('/outbound/sync', $b)->assertJsonPath('result.0', 'queued');
        $this->artisan('outbound:drain')->assertSuccessful();
        $this->assertDatabaseCount('outbound_receipts', 2);
        $this->assertDatabaseCount('outbound_days', 0);
    } finally {
        $lock->release();
    }
    $this->artisan('outbound:drain')->assertSuccessful();
    $this->postJson('/outbound/sync', $b)->assertJsonPath('result.0', 'ok')->assertJsonCount(2, 'data.0.scan');
    $this->actingAs($this->operator)->postJson('/outbound/sync', $a)->assertJsonPath('result.0', 'ok');
    $bWithoutTickets = ['date' => $b['date'], 'items' => $b['items']];
    $this->postJson('/outbound/sync', ['action' => 'undo'] + $bWithoutTickets)->assertForbidden();
    $this->actingAs($second)->postJson('/outbound/sync', ['action' => 'undo'] + $bWithoutTickets)->assertOk();
    $this->postJson('/outbound/sync', $b)->assertJsonCount(1, 'data.0.scan');
    $b['items'][0]['code'] = 'SPXTEST0003';
    $this->postJson('/outbound/sync', $b)->assertUnprocessable();
});

test('two devices using one account can upload the same code without two scans', function () {
    $a = $this->scan + ['tickets' => [(string) Str::uuid()]];
    $b = $this->scan + ['tickets' => [(string) Str::uuid()]];
    $this->actingAs($this->operator)->postJson('/outbound/sync', $a)->assertOk();
    $this->postJson('/outbound/sync', $b)->assertOk();
    $this->artisan('outbound:drain')->assertSuccessful();
    $this->postJson('/outbound/sync', $a)->assertJsonPath('result.0', 'ok');
    $this->postJson('/outbound/sync', $b)->assertJsonPath('result.0', 'exists')->assertJsonCount(1, 'data.0.scan');
});

test('Sheets failure retains receipts and later confirms without another device request', function () {
    $url = 'https://script.google.com/macros/s/mock/exec';
    config(['outbound.key' => 'test-secret', 'outbound.url' => $url]);
    $stores = array_fill(0, 4, ['scan' => [], 'online' => []]);
    $stores[0]['scan'][] = 'SPXTEST0001';
    Http::fake([$url => Http::sequence()->push(['error' => 'busy'])->push(['ok' => true, 'data' => $stores, 'result' => ['ok']])]);
    $a = $this->scan + ['tickets' => [(string) Str::uuid()]];
    $this->actingAs($this->operator)->postJson('/outbound/sync', $a)->assertJsonPath('result.0', 'queued');
    Http::assertNothingSent();
    $this->artisan('outbound:drain')->assertSuccessful();
    $this->assertDatabaseHas('outbound_receipts', ['attempts' => 1, 'result' => null]);
    $this->travel(10)->seconds();
    $this->artisan('outbound:drain')->assertSuccessful();
    $this->assertDatabaseHas('outbound_receipts', ['result' => 'ok']);
    $this->postJson('/outbound/sync', $a)->assertJsonPath('result.0', 'ok');
    Http::assertSentCount(2);
    Http::assertSent(fn ($request) => ! isset($request['tickets']) && $request['items'] === $this->scan['items']);
});

test('drain finishes several batches without any phones left open', function () {
    $this->actingAs($this->operator);
    foreach (array_chunk(range(1, 67), 30) as $numbers) {
        $batch = $this->scan;
        $batch['items'] = [];
        foreach ($numbers as $number) {
            $batch['items'][] = ['code' => 'BATCH'.$number] + $this->scan['items'][0];
            $batch['tickets'][] = (string) Str::uuid();
        }
        $this->postJson('/outbound/sync', $batch)->assertOk()->assertJsonPath('result.0', 'queued');
    }
    $this->artisan('outbound:drain')->assertSuccessful();
    $this->assertDatabaseMissing('outbound_receipts', ['result' => null]);
    $this->postJson('/outbound/sync', $batch)->assertJsonCount(67, 'data.0.scan');
});

test('phones on one account and shop confirm distinct labels independently', function () {
    $url = 'https://script.google.com/macros/s/mock/exec';
    config(['outbound.key' => 'test-secret', 'outbound.url' => $url]);
    $stores = array_fill(0, 4, ['scan' => [], 'online' => []]);
    $stores[0]['scan'] = ['SPXTEST0001', 'SPXTEST0002'];
    Http::fake([$url => Http::response(['ok' => true, 'data' => $stores, 'result' => ['ok', 'ok']])]);
    $a = $this->scan + ['tickets' => [(string) Str::uuid()]];
    $b = $this->scan + ['tickets' => [(string) Str::uuid()]];
    $b['items'][0]['code'] = 'SPXTEST0002';
    $this->actingAs($this->operator);
    foreach ([$a, $b] as $request) {
        $this->postJson('/outbound/sync', $request)->assertJsonPath('result.0', 'queued');
    }
    $this->artisan('outbound:drain')->assertSuccessful();
    foreach ([$b, $a] as $request) {
        $this->postJson('/outbound/sync', $request)->assertJsonPath('result.0', 'ok')->assertJsonPath('rechecked.0', false);
    }
    Http::assertSentCount(1);
});

test('a retry finding an existing label preserves the conflict and checks for another receipt', function (bool $prior) {
    $url = 'https://script.google.com/macros/s/mock/exec';
    config(['outbound.key' => 'test-secret', 'outbound.url' => $url]);
    $stores = array_fill(0, 4, ['scan' => [], 'online' => []]);
    $stores[0]['scan'][] = 'SPXTEST0001';
    $sequence = Http::sequence();
    if ($prior) {
        $sequence->push(['ok' => true, 'data' => $stores, 'result' => ['ok']]);
    }
    Http::fake([$url => $sequence->push(['error' => 'lost'])->push(['ok' => true, 'data' => $stores, 'result' => ['exists']])]);
    $this->actingAs($this->operator);
    if ($prior) {
        $this->postJson('/outbound/sync', $this->scan + ['tickets' => [(string) Str::uuid()]])->assertOk();
        $this->artisan('outbound:drain')->assertSuccessful();
    }
    $a = $this->scan + ['tickets' => [(string) Str::uuid()]];
    $this->postJson('/outbound/sync', $a)->assertJsonPath('result.0', 'queued');
    $this->artisan('outbound:drain')->assertSuccessful();
    $this->travel(10)->seconds();
    $this->artisan('outbound:drain')->assertSuccessful();
    $this->postJson('/outbound/sync', $a)->assertJsonPath('result.0', 'exists')->assertJsonPath('rechecked.0', ! $prior);
})->with([true, false]);

test('Sheets receives the complete tab date across years and rejects invalid days', function () {
    $url = 'https://script.google.com/macros/s/mock/exec';
    config(['outbound.key' => 'test-secret', 'outbound.url' => $url]);
    Http::fake([$url => Http::response(['ok' => true, 'data' => array_fill(0, 4, ['scan' => [], 'online' => []]), 'result' => []])]);
    $this->actingAs($this->operator);
    foreach (['31122026', '01012027', '29022028'] as $date) {
        $this->postJson('/outbound/sync', ['date' => $date, 'action' => 'create'])->assertOk();
        Http::assertSent(fn ($request) => $request['date'] === $date && $request['action'] === 'create');
    }
    $this->postJson('/outbound/sync', ['date' => '29022027', 'action' => 'create'])->assertUnprocessable();
    Http::assertSentCount(3);
});
