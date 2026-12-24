<div class="space-y-6 text-slate-800 dark:text-slate-100">
    <header class="rounded-2xl bg-emerald-900 p-6 text-white">
        <p class="text-xs font-semibold uppercase tracking-widest text-emerald-200">Finance / Kepegawaian</p>
        <h1 class="mt-2 text-2xl font-bold">Payroll & Slip Gaji</h1>
        <p class="mt-1 text-sm text-emerald-100">Periode 7 hari, penyesuaian gaji, arsip pembayaran dan slip Bandung.</p>
        <a class="mt-3 inline-block text-sm underline" href="{{ route('staff.index') }}">← Kembali ke absensi</a>
    </header>

    @if($message)<p class="rounded-lg bg-emerald-100 p-3 text-emerald-900" role="status">{{ $message }}</p>@endif
    @if($errors->any())<div class="rounded-lg bg-red-100 p-3 text-red-800" role="alert">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif

    <section class="app-card space-y-4 p-5">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <label class="text-sm">Awal periode <input type="date" wire:model.live="weekStart" class="app-input mt-1 block"></label>
            <span class="rounded-full px-3 py-2 text-sm font-bold {{ $run ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-900' }}">{{ $run ? 'Final / terkunci' : 'Draft / estimasi' }}</span>
        </div>
        <p class="text-sm text-slate-500">Periode {{ $preview['from'] }} s.d. {{ $preview['to'] }}. Gaji mengikuti snapshot tarif absensi, bukan tarif master terbaru.</p>
        <div class="grid gap-3 sm:grid-cols-3">
            <div class="rounded-xl bg-slate-100 p-4 dark:bg-slate-800"><small>Gaji reguler + lembur</small><p class="text-xl font-bold">Rp {{ number_format($items->sum(fn($i) => $i->regular_amount + $i->overtime_amount), 0, ',', '.') }}</p></div>
            <div class="rounded-xl bg-slate-100 p-4 dark:bg-slate-800"><small>Premi</small><p class="text-xl font-bold">Rp {{ number_format($items->sum('premi_amount'), 0, ',', '.') }}</p></div>
            <div class="rounded-xl bg-slate-100 p-4 dark:bg-slate-800"><small>Total dibayarkan</small><p class="text-xl font-bold">Rp {{ number_format($items->sum('net_amount'), 0, ',', '.') }}</p></div>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full min-w-[800px] text-sm">
                <thead class="bg-slate-100 text-left dark:bg-slate-800"><tr>@foreach(['Nama','Bagian','Hadir','Reguler','Lembur','Premi','Potongan','Netto'] as $heading)<th class="p-3">{{ $heading }}</th>@endforeach</tr></thead>
                <tbody>@forelse($items as $item)<tr class="border-b border-slate-200 dark:border-slate-700">
                    <td class="p-3">{{ $item->employee_name }}</td><td class="p-3">{{ $item->department ?? '-' }}</td><td class="p-3">{{ $item->present_days }}</td>
                    @foreach(['regular_amount','overtime_amount','premi_amount','deduction_amount','net_amount'] as $field)<td class="p-3">Rp {{ number_format($item->$field, 0, ',', '.') }}</td>@endforeach
                </tr>@empty<tr><td colspan="8" class="p-4">Belum ada data periode ini.</td></tr>@endforelse</tbody>
            </table>
        </div>
        <div class="flex flex-wrap gap-3">
            @if($run)
                <a class="app-btn-primary" target="_blank" rel="noopener" href="{{ route('staff.payroll.slips', $run->id) }}">Cetak slip gaji PDF</a>
                <a class="app-btn-secondary" target="_blank" rel="noopener" href="{{ route('staff.payroll.receipt', $run->id) }}">Cetak tanda terima PDF</a>
            @else
                <button type="button" wire:click="finalize" wire:confirm="Finalisasi payroll? Nominal akan diarsipkan sebagai snapshot dan tidak bisa diedit melalui layar ini." wire:loading.attr="disabled" class="app-btn-primary">Finalisasi & arsip payroll</button>
            @endif
        </div>
    </section>

    @unless($run)
    <section class="app-card space-y-4 p-5">
        <h2 class="text-lg font-bold">Tambah premi / potongan</h2>
        <p class="text-sm text-slate-500">Masukkan nominal positif. Premi menambah gaji, jenis lainnya mengurangi gaji. Hindari menghitung potongan tidak masuk dua kali: gaji reguler sudah nol pada status selain hadir.</p>
        <form wire:submit="addAdjustment" class="grid gap-3 sm:grid-cols-2 lg:grid-cols-5">
            <label>Karyawan<select wire:model="employeeId" class="app-input mt-1 w-full"><option value="">Pilih karyawan</option>@foreach($employees as $e)<option value="{{ $e->id }}">{{ $e->name }}</option>@endforeach</select></label>
            <label>Jenis<select wire:model="type" class="app-input mt-1 w-full">@foreach(\App\Services\StaffPayroll::TYPES as $kind)<option value="{{ $kind }}">{{ str_replace('_', ' ', ucfirst($kind)) }}</option>@endforeach</select></label>
            <label>Nominal (Rp)<input type="number" min="1" wire:model="amount" class="app-input mt-1 w-full"></label>
            <label>Catatan<input wire:model="note" maxlength="255" class="app-input mt-1 w-full"></label>
            <button type="submit" class="app-btn-primary self-end">Simpan penyesuaian</button>
        </form>
        <div class="overflow-x-auto"><table class="w-full text-sm"><thead><tr><th class="p-2 text-left">Karyawan</th><th>Jenis</th><th>Nominal</th><th>Catatan</th><th>Aksi</th></tr></thead><tbody>
            @forelse($adjustments as $a)<tr class="border-t"><td class="p-2">{{ $a->name }}</td><td>{{ str_replace('_',' ',$a->type) }}</td><td>Rp {{ number_format($a->amount, 0, ',', '.') }}</td><td>{{ $a->note }}</td><td><button wire:click="removeAdjustment({{ $a->id }})" wire:confirm="Hapus penyesuaian ini?" class="text-red-600">Hapus</button></td></tr>
            @empty<tr><td colspan="5" class="p-3">Belum ada penyesuaian.</td></tr>@endforelse
        </tbody></table></div>
    </section>
    @endunless

    <section class="app-card p-5">
        <h2 class="mb-3 text-lg font-bold">Riwayat payroll final</h2>
        @forelse($runs as $history)<div class="flex flex-wrap items-center justify-between gap-3 border-b p-3">
            <span>{{ $history->period_start }} – {{ $history->period_end }}</span>
            <strong>Rp {{ number_format($history->net_total, 0, ',', '.') }}</strong>
            <a href="{{ route('staff.payroll.slips', $history->id) }}" target="_blank" rel="noopener" class="text-emerald-600 underline">Slip PDF</a>
        </div>@empty<p class="text-sm text-slate-500">Belum ada pembayaran yang difinalisasi.</p>@endforelse
    </section>
</div>
