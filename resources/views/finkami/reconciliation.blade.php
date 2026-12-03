<x-app-layout>
    <style>
        .fr{max-width:1100px;margin:auto;color:#334155}.dark .fr{color:#e2e8f0}.fr h1{font-size:26px;font-weight:800}.fr h2{font-size:18px;font-weight:700;margin-bottom:12px}.fr-panel{border:1px solid #94a3b855;border-radius:14px;padding:18px;margin:16px 0;background:#fff}.dark .fr-panel{background:#0f172a}.fr p{margin:8px 0}.fr button{background:#047857;color:white;padding:10px 16px;border-radius:8px}.fr input{max-width:100%;margin:12px 0}.fr table{width:100%;border-collapse:collapse}.fr td,.fr th{padding:10px;border-bottom:1px solid #94a3b844;text-align:right;white-space:nowrap}.fr td:first-child,.fr th:first-child{text-align:left}.fr-scroll{overflow:auto}.fr-alert{border-left:4px solid #d97706;padding:10px}.fr a{color:#059669;text-decoration:underline}
    </style>
    <section class="fr">
        <a href="{{ route('finkami.index') }}">← Marketplace Analytics</a>
        <h1>Rekonsiliasi Shopee vs FinKami</h1>
        <p>Bandingkan ringkasan dana dilepaskan dari PDF Shopee dengan laporan FinKami. Tidak mengubah transaksi atau menyimpan file unggahan.</p>
        <div class="fr-panel">
            <form method="POST" enctype="multipart/form-data" action="{{ route('finkami.reconciliation') }}">
                @csrf
                <label for="report">Catatan Transaksi Penghasilan Shopee (PDF, maksimal 5 MB)</label><br>
                <input id="report" name="report" type="file" accept="application/pdf" required>
                <button type="submit">Bandingkan laporan</button>
            </form>
            @error('report') <p role="alert">{{ $message }}</p> @enderror
        </div>
        @if ($error)<p class="fr-alert" role="alert">{{ $error }}</p>@endif
        @if ($summary)
            @php
                $v = $summary['values'];
                $money = fn($n) => is_numeric($n) ? 'Rp '.number_format($n,0,',','.') : '—';
            @endphp
            <div class="fr-panel">
                <h2>Shopee · {{ $summary['from'] }} — {{ $summary['to'] }}</h2>
                <div class="fr-scroll"><table><thead><tr><th>Komponen</th><th>Nominal</th></tr></thead><tbody>
                @foreach ($summary['labels'] as $key => $label)
                    <tr><td>{{ $label }}</td><td>{{ $money($v[$key]) }}</td></tr>
                @endforeach
                </tbody></table></div>
                <p>Penghasilan sebelum biaya penyesuaian terpisah.</p>
            </div>
            @if ($report)
                @php
                    $stores = data_get($report,'data.scope.included_stores',[]);
                    $statements = data_get($report,'data.combined',[]);
                    $single = is_array($stores) && count($stores) === 1 && strtolower((string) data_get($stores, '0.marketplace')) === 'shopee';
                @endphp
                <div class="fr-panel">
                    <h2>Perbandingan FinKami</h2>
                    <p>Basis yang diminta: tanggal dana dilepas (payout_date). Waktu data: {{ $report['generated_at'] ?? 'Tidak tersedia' }}</p>
                    <p class="fr-alert">Pastikan toko dan basis yang dikembalikan API sama dengan PDF. Selisih berikut bukan bukti penyebab per pesanan.</p>
                    @if (!$single)
                        <p>Perbandingan dinonaktifkan: laporan API tidak menunjukkan tepat satu toko Shopee. Jangan membandingkan laporan gabungan beberapa toko dengan satu PDF.</p>
                    @else
                        @foreach ($stores as $store)
                            <p>Toko: {{ $store['name'] ?? 'Tidak diketahui' }} · {{ $store['marketplace'] ?? 'Tidak diketahui' }}</p>
                        @endforeach
                        @foreach ($statements as $statement)
                            @continue(str_contains((string) ($statement['basis'] ?? ''), 'unsettled'))
                            <h2>{{ $statement['label'] ?? $statement['basis'] ?? 'Laporan API' }}</h2>
                            <div class="fr-scroll"><table><thead><tr><th>Komponen pembanding</th><th>Shopee</th><th>FinKami</th><th>Selisih F - S</th></tr></thead><tbody>
                            @foreach (['gross_revenue'=>['Harga produk vs omzet','product'],'net_revenue'=>['Penghasilan vs pendapatan bersih','income']] as $field => [$label,$key])
                                @php($actual = $statement[$field] ?? null)
                                <tr><td>{{ $label }}</td><td>{{ $money($v[$key]) }}</td><td>{{ $money($actual) }}</td><td>{{ is_numeric($actual) ? $money($actual-$v[$key]) : '—' }}</td></tr>
                            @endforeach
                            </tbody></table></div>
                            <p>Definisi omzet dan pendapatan dapat berbeda. Rincian biaya API ditampilkan tanpa pemetaan otomatis agar tidak menyimpulkan komponen yang belum terverifikasi.</p>
                            <div class="fr-scroll"><table><thead><tr><th>Potongan FinKami</th><th>Nominal API</th></tr></thead><tbody>
                            @foreach (($statement['platform_fee_breakdown'] ?? []) as $fee)
                                <tr><td>{{ $fee['name'] ?? '—' }}</td><td>{{ $money($fee['amount'] ?? null) }}</td></tr>
                            @endforeach
                            </tbody></table></div>
                        @endforeach
                    @endif
                </div>
            @endif
        @endif
    </section>
</x-app-layout>
