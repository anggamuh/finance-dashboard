<?php

namespace App\Http\Controllers;

use App\Services\FinkamiMonitor;
use Illuminate\Http\Request;
use Illuminate\Http\Client\ConnectionException;
use RuntimeException;

class FinkamiMonitorController extends Controller
{
    public function __invoke(Request $request, FinkamiMonitor $monitor)
    {
        $today = now('Asia/Jakarta');
        $filters = validator(array_merge([
            'from' => $today->copy()->startOfMonth()->toDateString(),
            'to' => $today->toDateString(),
        ], $request->only(['from', 'to'])), [
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
        ])->validate();
        $report = null;
        $error = null;
        if (\Carbon\Carbon::parse($filters['from'])->diffInDays(\Carbon\Carbon::parse($filters['to'])) > 365) {
            $error = 'Pilih periode maksimal 366 hari.';
        } else {
            try {
                $report = $monitor->report($filters);
            } catch (ConnectionException $e) {
                $error = 'Koneksi FinKami tidak tersedia.';
            } catch (RuntimeException $e) {
                // Never expose upstream exception text or credentials.
                $error = $e instanceof \App\Services\FinkamiReportException ? $e->getMessage() : 'Laporan tidak tersedia.';
            }
        }
        return response()->view('finkami.monitor', compact('filters', 'report', 'error'))
            ->header('Cache-Control', 'private, no-store');
    }
}
