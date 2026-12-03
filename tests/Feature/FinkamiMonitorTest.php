<?php
namespace Tests\Feature;

use App\Services\FinkamiMonitor;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class FinkamiMonitorTest extends TestCase
{
    public function test_report_uses_get_and_caches_success(): void
    {
        config(['finkami.key' => 'test-key', 'cache.default' => 'array']);
        Http::preventStrayRequests();
        Http::fake(['https://api.finkami.com/profit-loss*' => Http::response([
            'data' => ['combined' => [['gross_revenue' => 123]]],
            'meta' => ['generated_at' => '2026-01-01T00:00:00Z'],
        ])]);
        $query = ['from' => '2026-01-01', 'to' => '2026-01-02'];
        $monitor = app(FinkamiMonitor::class);
        $this->assertSame(123, $monitor->report($query)['data']['combined'][0]['gross_revenue']);
        $monitor->report($query);
        Http::assertSentCount(1);
        Http::assertSent(fn ($request) => $request->method() === 'GET' && $request->hasHeader('Authorization', 'Bearer test-key'));
    }

    public function test_missing_key_never_calls_api(): void
    {
        config(['finkami.key' => null]);
        Http::fake();
        try {
            app(FinkamiMonitor::class)->report([]);
            $this->fail('Expected configuration error');
        } catch (\RuntimeException $e) {
            $this->assertSame('FINKAMI_API_KEY belum dikonfigurasi.', $e->getMessage());
        }
        Http::assertNothingSent();
    }
}
