<x-app-layout>
    <style>
        .fk{color:#334155;max-width:1400px;margin:auto}.dark .fk{color:#e2e8f0}.fk h1{font-size:28px;font-weight:800}.fk h2{font-size:18px;font-weight:700;margin-bottom:12px}.fk p{margin:6px 0}.fk-panel{background:#fff;border:1px solid #e2e8f0;border-radius:16px;padding:20px;margin:16px 0}.dark .fk-panel{background:#0f172a;border-color:#334155}.fk-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(210px,1fr));gap:12px}.fk-metric{border:1px solid #94a3b855;border-radius:12px;padding:16px;overflow-wrap:anywhere}.fk-metric strong{display:block;font-size:22px;margin-top:8px}.fk-muted{color:#64748b;font-size:13px}.dark .fk-muted{color:#94a3b8}.fk form{display:flex;flex-wrap:wrap;align-items:end;gap:12px}.fk label{display:grid;gap:5px}.fk input{border:1px solid #94a3b8;border-radius:8px;padding:8px;background:transparent;color:inherit}.fk button{background:#047857;color:white;border-radius:8px;padding:10px 18px}.fk-table{overflow:auto}.fk table{width:100%;border-collapse:collapse}.fk td,.fk th{padding:10px;text-align:left;border-bottom:1px solid #94a3b844}.fk td:last-child,.fk th:last-child{text-align:right}.fk-warning{border-left:4px solid #d97706;padding:12px;margin:12px 0}.fk-tag{font-size:12px;color:#059669;font-weight:700;letter-spacing:1px}
    </style>
    <section class="fk">
        <span class="fk-tag">FINKAMI / READ ONLY</span>
        <h1>Marketplace Analytics</h1>
        <p><a style="color:#059669;text-decoration:underline" href="{{ route('finkami.reconciliation') }}">Rekonsiliasi Shopee vs FinKami →</a></p>
        <p class="fk-muted">Monitoring seluruh toko. Pengelolaan data tetap di FinKami.</p>
        <div class="fk-panel">
            <form method="GET" action="{{ route('finkami.index') }}">
                <label>Dari <input type="date" name="from" required value="{{ old('from', $filters['from']) }}"></label>
                <label>Sampai <input type="date" name="to" required value="{{ old('to', $filters['to']) }}"></label>
                <button type="submit">Tampilkan laporan</button>
            </form>
            @foreach ($errors->all() as $message)
                <p role="alert">{{ $message }}</p>
            @endforeach
        </div>
        @if ($error)
            <div class="fk-panel" role="alert">{{ $error }}</div>
        @elseif ($report)
            @php
                $data = $report['data'];
                $rupiah = fn ($v) => is_numeric($v) ? 'Rp '.number_format($v, 0, ',', '.') : '—';
            @endphp
            <p class="fk-muted">Data API: {{ $report['generated_at'] ?? 'Waktu tidak tersedia' }} · Cache 15 menit</p>
            @if (data_get($data, 'scope.duplicate_stores.group_count', 0) > 0)
                <div class="fk-warning" role="alert">FinKami mendeteksi koneksi toko duplikat. Total bisa terhitung ganda; periksa toko di FinKami.</div>
            @endif
            @if ($filters['to'] >= now('Asia/Jakarta')->toDateString())
                <p class="fk-warning">Periode mencakup hari ini; angka belum final.</p>
            @endif
            @forelse ($data['combined'] as $statement)
                <div class="fk-panel">
                    <h2>{{ $statement['label'] ?? $statement['basis'] ?? 'Laporan gabungan' }}</h2>
                    <div class="fk-grid">
                        @foreach (['gross_revenue'=>'Omzet kotor','net_revenue'=>'Pendapatan bersih','total_platform_fees'=>'Biaya marketplace','cogs'=>'HPP','gross_profit'=>'Laba kotor','total_operating_expenses'=>'Beban operasional','net_profit'=>'Laba bersih'] as $field => $label)
                            <div class="fk-metric"><span class="fk-muted">{{ $label }}</span><strong>{{ $rupiah($statement[$field] ?? null) }}</strong></div>
                        @endforeach
                        <div class="fk-metric"><span class="fk-muted">Margin laba bersih</span><strong>{{ is_numeric($statement['net_profit_margin_pct'] ?? null) ? $statement['net_profit_margin_pct'].'%' : '—' }}</strong></div>
                    </div>
                    @foreach (['platform_fee_breakdown'=>['Rincian potongan','name'],'operating_expenses'=>['Rincian beban','subcategory']] as $field => [$heading,$name])
                        @if (!empty($statement[$field]))
                            <h2 style="margin-top:24px">{{ $heading }}</h2>
                            <div class="fk-table"><table><thead><tr><th>Keterangan</th><th>Jumlah</th></tr></thead><tbody>
                            @foreach ($statement[$field] as $item)
                                <tr><td>{{ $item[$name] ?? '—' }}</td><td>{{ $rupiah($item['amount'] ?? null) }}</td></tr>
                            @endforeach
                            </tbody></table></div>
                        @endif
                    @endforeach
                </div>
            @empty
                <div class="fk-panel">Tidak ada laporan untuk periode ini.</div>
            @endforelse
            <div class="fk-panel">
                <h2>Toko dalam laporan</h2>
                <div class="fk-table"><table><thead><tr><th>Toko</th><th>Marketplace</th><th>Basis</th></tr></thead><tbody>
                    @forelse (data_get($data, 'scope.included_stores', []) as $store)
                        <tr><td>{{ $store['name'] ?? '—' }}</td><td>{{ $store['marketplace'] ?? '—' }}</td><td>{{ $store['calculation_basis'] ?? '—' }}</td></tr>
                    @empty
                        <tr><td colspan="3">Tidak ada toko.</td></tr>
                    @endforelse
                </tbody></table></div>
            </div>
        @endif
    </section>
</x-app-layout>
