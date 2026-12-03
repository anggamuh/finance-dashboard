<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class FinkamiMonitor
{
    public function report(array $query): array
    {
        $key = (string) config('finkami.key');
        if ($key === '') {
            throw new RuntimeException('FINKAMI_API_KEY belum dikonfigurasi.');
        }
        $cacheKey = 'finkami:profit:'.hash('sha256', $key.json_encode($query));
        return Cache::remember($cacheKey, 900, function () use ($key, $query) {
            $response = Http::withToken($key)->acceptJson()->withoutRedirecting()
                ->connectTimeout(5)->timeout(25)->get('https://api.finkami.com/profit-loss', $query);
            if (!$response->successful()) {
                throw new RuntimeException(match ($response->status()) {
                    401, 403 => 'Akses FinKami ditolak. Periksa konfigurasi API.',
                    402 => 'Langganan FinKami tidak aktif.',
                    429, 503 => 'FinKami sedang sibuk. Coba lagi beberapa saat.',
                    422 => 'Periode laporan terlalu besar. Pilih periode lebih pendek.',
                    default => 'Laporan FinKami tidak tersedia.',
                });
            }
            $data = $response->json('data');
            if (!is_array($data) || !is_array($data['combined'] ?? null)) {
                throw new RuntimeException('Format laporan FinKami tidak dikenali.');
            }
            return ['data' => $data, 'generated_at' => $response->json('meta.generated_at')];
        });
    }
}
