<?php

namespace App\Http\Controllers;

use App\Services\FinkamiMonitor;
use App\Services\ShopeeSettlementSummary;
use Illuminate\Http\Request;

class FinkamiReconciliationController extends Controller
{
    public function __invoke(Request $request, ShopeeSettlementSummary $parser, FinkamiMonitor $monitor)
    {
        $summary = null;
        $report = null;
        $error = null;
        if ($request->isMethod('post')) {
            $request->validate(['report' => ['required','file','mimes:pdf','max:5120']]);
            try {
                $summary = $parser->parse($request->file('report')->getRealPath());
            } catch (\InvalidArgumentException $e) {
                $error = 'PDF tidak cocok dengan format ringkasan Shopee atau totalnya tidak konsisten.';
            } catch (\Throwable $e) {
                $error = 'PDF tidak dapat dibaca.';
            }
            if ($summary) {
                try {
                    if (\Carbon\Carbon::parse($summary['from'])->diffInDays(\Carbon\Carbon::parse($summary['to'])) > 31 || $summary['from'] > $summary['to']) {
                        throw new \App\Services\FinkamiReportException('Periode PDF harus valid dan maksimal 32 hari.');
                    }
                    $report = $monitor->report([
                        'from' => $summary['from'], 'to' => $summary['to'],
                        'date_basis' => 'payout_date',
                    ]);
                } catch (\App\Services\FinkamiReportException $e) {
                    $error = $e->getMessage();
                } catch (\Illuminate\Http\Client\ConnectionException $e) {
                    $error = 'Koneksi ke FinKami gagal atau timeout. Coba lagi nanti.';
                } catch (\Throwable $e) {
                    $error = 'Laporan FinKami tidak tersedia untuk periode PDF. Periksa koneksi dan basis laporan.';
                }
            }
        }
        return response()->view('finkami.reconciliation', compact('summary','report','error'))
            ->header('Cache-Control', 'private, no-store');
    }
}
