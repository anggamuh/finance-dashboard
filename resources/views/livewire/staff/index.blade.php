<div class="space-y-6 text-gray-800 dark:text-white staff-workspace" x-data="{ tab: 'daily' }">
    <header class="staff-hero">
        <div><small>FINANCE / KEPEGAWAIAN</small><h1 class="text-2xl font-bold sm:text-3xl">Absensi &amp; Gaji</h1><p>Kelola kehadiran, karyawan, dan estimasi penggajian dalam satu tempat.</p></div>
        <div class="flex flex-wrap items-center gap-3"><a href="{{ route('staff.payroll') }}" class="rounded-lg bg-emerald-100 px-4 py-2 text-sm font-semibold text-emerald-900 hover:bg-white">Payroll, Premi & Slip PDF →</a><span>{{ $date }}</span></div>
    </header>
    <div class="staff-metrics">
        <div class="app-card staff-metric"><small>Karyawan aktif</small><strong>{{ $employees->where('active',true)->count() }}</strong></div>
        <div class="app-card staff-metric"><small>Absensi tersimpan · {{ $date }}</small><strong>{{ count($savedIds) }}</strong></div>
        <div class="app-card staff-metric"><small>Estimasi gaji 7 hari</small><strong>Rp {{ number_format($summary->sum(fn($s)=>round($s->total)),0,',','.') }}</strong></div>
    </div>
    <nav class="staff-tabs" aria-label="Menu kepegawaian">
        @foreach(['daily'=>'Absensi harian','employees'=>'Karyawan','payroll'=>'Rekap gaji','import'=>'Import data'] as $key=>$label)
            <button type="button" @click="tab = '{{ $key }}'" :class="tab === '{{ $key }}' ? 'staff-tab-active' : ''" :aria-pressed="tab === '{{ $key }}'">{{ $label }}</button>
        @endforeach
    </nav>
    @if($message)<p role="status" class="text-emerald-600">{{ $message }}</p>@endif
    @if($errors->any())<div role="alert" class="text-red-500">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
    <section x-show="tab === 'import'" x-cloak class="app-card staff-panel space-y-4">
        <h2 class="font-bold text-lg">Import absensi bulanan</h2>
        <p class="text-sm text-gray-500">Salin tabel Excel (termasuk judul kolom) atau tabel Markdown, lalu tempel di bawah. H = hadir, S = sakit, I = izin, A = alpa, C = cuti, L = libur. Sel kosong diabaikan; absensi yang sudah tersimpan tidak ditimpa.</p>
        <form wire:submit.prevent="importMonthly" novalidate class="space-y-3">
            <div class="grid gap-3 sm:grid-cols-3">
                <label>Bulan<input type="month" wire:model="importMonth" required class="app-input w-full"></label>
                <label>Standar kerja (menit/hari)<input type="number" min="1" max="1440" wire:model="importStandard" required class="app-input w-full"></label>
                <label>Tarif lembur karyawan baru (Rp/jam)<input type="number" min="0" wire:model="importOvertime" required class="app-input w-full"></label>
            </div>
            <textarea wire:model="importText" rows="8" required maxlength="300000" class="app-input w-full font-mono text-sm" placeholder="Tempel tabel beserta header Nama Karyawan, Bagian, 1, 2, ..., Gaji Harian"></textarea>
            <label class="flex gap-2 items-start"><input type="checkbox" wire:model="importConfirmed" required> Saya konfirmasi bulan, gaji, dan asumsi semua H bekerja penuh sesuai standar; lembur 0 dan status lain tanpa upah reguler. Koreksi jam aktual setelah import.</label>
            <div role="alert" aria-live="polite">
                @foreach(['importMonth','importStandard','importOvertime','importText','importConfirmed'] as $field)
                    @error($field)<p class="text-red-600 dark:text-red-400 text-sm">{{ $message }}</p>@enderror
                @endforeach
            </div>
            @if($importFeedback)<p role="status" class="text-emerald-600">{{ $importFeedback }}</p>@endif
            <button type="button" wire:click="importMonthly" class="app-btn-primary" wire:loading.attr="disabled" wire:target="importMonthly">
                <span wire:loading.remove wire:target="importMonthly">Import data</span>
                <span wire:loading wire:target="importMonthly">Sedang mengimpor...</span>
            </button>
        </form>
    </section>
    <section x-show="tab === 'employees'" x-cloak class="app-card staff-panel space-y-4">
        <h2 class="font-bold text-lg">Data karyawan</h2>
        @error('deleteEmployee')<p role="alert" class="text-red-600">{{ $message }}</p>@enderror
        <p class="text-sm text-gray-500">{{ $editingId ? 'Sedang mengedit karyawan' : 'Tambah master karyawan baru' }}</p>
        <form wire:submit="saveEmployee" class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4 items-end">
            <label>Nama<input wire:model="name" class="app-input w-full" required></label>
            <label>Bagian<input wire:model="department" class="app-input w-full"></label>
            <label>Gaji / hari (Rp)<input type="number" min="0" wire:model="dailyRate" class="app-input w-full" required></label>
            <label>Standar kerja (menit/hari)<input type="number" min="1" max="1440" wire:model="standardMinutes" class="app-input w-full" required><small class="text-gray-500">8 jam = 480 menit</small></label>
            <label>Lembur / jam (Rp)<input type="number" min="0" wire:model="overtimeRate" class="app-input w-full" required></label>
            <button class="app-btn-primary" wire:loading.attr="disabled">{{ $editingId ? 'Update' : 'Tambah karyawan' }}</button>
            @if($editingId)<button type="button" wire:click="cancelEmployee" class="app-btn-secondary">Batal edit</button>@endif
        </form>
        <input type="search" wire:model.live.debounce.300ms="employeeSearch" placeholder="Cari nama atau bagian..." aria-label="Cari karyawan" class="app-input w-full sm:w-80">
        <div class="overflow-x-auto"><table class="w-full text-sm text-left"><thead><tr><th>Nama</th><th>Bagian</th><th>Gaji/hari</th><th>Standar kerja</th><th>Lembur/jam</th><th>Aksi</th></tr></thead><tbody>
        @forelse($visibleEmployees as $e)<tr wire:key="employee-{{ $e->id }}" class="border-b dark:border-gray-700"><td class="py-3">{{ $e->name }} {{ $e->active ? '' : '(Nonaktif)' }}</td><td>{{ $e->department ?? '-' }}</td><td>Rp {{ number_format($e->daily_rate ?? $e->hourly_rate * 8,0,',','.') }} @if($e->daily_rate === null)<small>(estimasi lama)</small>@endif</td><td>{{ number_format(($e->standard_minutes ?? 480)/60,2,',','.') }} jam</td><td>Rp {{ number_format($e->overtime_rate,0,',','.') }}</td><td><button type="button" wire:click="editEmployee({{ $e->id }})" class="text-emerald-600 mr-3">Edit</button><button type="button" wire:confirm="Perubahan status akan memuat ulang absensi." wire:click="toggleEmployee({{ $e->id }})">{{ $e->active ? 'Nonaktifkan' : 'Aktifkan' }}</button><button type="button" wire:click="deleteEmployee({{ $e->id }})" wire:confirm="Hapus karyawan ini secara permanen? Karyawan dengan riwayat absensi tidak dapat dihapus." wire:loading.attr="disabled" class="ml-3 text-red-600">Hapus</button></td></tr>@empty<tr><td colspan="6" class="py-6">Tidak ada karyawan yang cocok.</td></tr>@endforelse
        </tbody></table></div>
    </section>
    <section x-show="tab === 'daily'" x-cloak class="app-card staff-panel space-y-4">
        <h2 class="font-bold text-lg">Absensi harian</h2>
        <div class="flex flex-wrap gap-3"><label>Tanggal <input type="date" wire:model.live="date" class="app-input"></label><button type="button" wire:click="markAllPresent" class="app-btn-secondary">Hadir semua (isi jam standar)</button></div>
        <p class="text-sm text-gray-500">Masukkan menit kerja reguler dan lembur secara terpisah. Status kosong tidak disimpan. Simpan sebelum mengganti tanggal atau master karyawan.</p>
        <form wire:submit="saveDay">
        <div class="overflow-x-auto"><table class="w-full min-w-[720px] text-sm text-left"><thead><tr><th>Nama</th><th>Status</th><th>Menit kerja</th><th>Menit lembur</th><th>Catatan</th><th>Aksi</th></tr></thead><tbody>
        @forelse($rows as $id=>$row)
        <tr wire:key="day-{{ $date }}-{{ $id }}" class="border-b dark:border-gray-700">
        <td class="py-3">{{ $employees->firstWhere('id',$id)->name ?? '-' }}</td>
        <td><select wire:model="rows.{{ $id }}.status" class="app-input"><option value="">Belum diisi</option>@foreach(['hadir','izin','sakit','alpa','cuti','libur'] as $status)<option value="{{ $status }}">{{ ucfirst($status) }}</option>@endforeach</select></td>
        <td><input aria-label="Menit kerja" type="number" min="0" max="1440" wire:model="rows.{{ $id }}.work_minutes" class="app-input w-28"></td>
        <td><input aria-label="Menit lembur" type="number" min="0" max="1440" wire:model="rows.{{ $id }}.overtime_minutes" class="app-input w-28"></td>
        <td><input aria-label="Catatan" wire:model="rows.{{ $id }}.note" maxlength="255" class="app-input"></td><td>@if(in_array($id,$savedIds))<button type="button" wire:click="deleteAttendance({{ $id }}, '{{ $date }}')" wire:confirm="Hapus absensi pada tanggal ini? Rekap gaji akan berubah." wire:loading.attr="disabled" class="text-red-600">Hapus</button>@endif</td></tr>
        @empty<tr><td colspan="6" class="py-6">Belum ada karyawan aktif.</td></tr>@endforelse
        </tbody></table></div>
        <button class="app-btn-primary mt-4" wire:loading.attr="disabled">Simpan absensi</button>
        </form>
    </section>
    <section x-show="tab === 'payroll'" x-cloak class="app-card staff-panel space-y-4">
        <h2 class="font-bold text-lg">Rekap gaji 7 hari</h2>
        <label>Awal periode <input type="date" wire:model.live="weekStart" class="app-input"></label>
        @if($end)<p class="text-sm text-gray-500">Sampai {{ $end }} • Gaji harian × menit kerja / standar menit + lembur. Data lama tetap memakai tarif per jam tersimpan. Belum merupakan pembayaran atau transaksi.</p>@endif
        <div class="overflow-x-auto"><table class="w-full min-w-[600px] text-sm text-left"><thead><tr><th>Nama</th><th>Hadir</th><th>Jam reguler</th><th>Jam lembur</th><th>Estimasi gaji</th></tr></thead><tbody>
        @forelse($summary as $s)<tr class="border-b dark:border-gray-700"><td class="py-3">{{ $s->name }}</td><td>{{ $s->present_days }}</td><td>{{ number_format($s->minutes/60,2,',','.') }}</td><td>{{ number_format($s->overtime/60,2,',','.') }}</td><td>Rp {{ number_format($s->total,0,',','.') }}</td></tr>
        @empty<tr><td colspan="5" class="py-6">Belum ada absensi pada periode ini.</td></tr>@endforelse
        </tbody></table></div>
        <p class="font-semibold">Total estimasi periode: Rp {{ number_format($summary->sum(fn($s)=>round($s->total)),0,',','.') }}</p>
    </section>

<style>
.staff-workspace .staff-hero{display:flex;justify-content:space-between;align-items:center;gap:16px;flex-wrap:wrap;background:#064e3b;color:#fff;border-radius:16px;padding:24px}
.staff-hero small{letter-spacing:.13em;font-size:11px;font-weight:700;color:#a7f3d0}
.staff-hero p{color:#d1fae5;font-size:14px;margin-top:6px}
.staff-hero span{font-size:13px;border:1px solid #6ee7b7;border-radius:8px;padding:8px 12px}
.staff-metrics{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:12px}
.staff-metric{padding:18px;min-width:0}.staff-metric small{display:block;color:#64748b;font-size:12px}.dark .staff-metric small{color:#cbd5e1}
.staff-metric strong{display:block;font-size:clamp(17px,2vw,26px);margin-top:6px;overflow-wrap:anywhere}
.staff-tabs{display:flex;gap:8px;overflow:auto;padding:4px 0}
.staff-tabs button{white-space:nowrap;padding:10px 16px;border:1px solid #cbd5e1;border-radius:9px;font-weight:600;font-size:14px}
.dark .staff-tabs button{border-color:#475569}.staff-tabs .staff-tab-active{background:#047857;color:#fff;border-color:#047857}
.staff-panel{padding:24px}.staff-panel table{border-collapse:separate;border-spacing:0;white-space:nowrap}
.staff-panel th{padding:12px;background:#f1f5f9;color:#475569;font-size:12px;text-align:left}
.dark .staff-panel th{background:#1e293b;color:#cbd5e1}
.staff-panel td{padding:10px 12px;border-bottom:1px solid #e2e8f0}
.dark .staff-panel td{border-color:#334155}
.staff-panel label{font-size:13px;font-weight:500}.staff-panel label input:not([type=checkbox]){display:block;margin-top:5px}
@media(max-width:640px){.staff-metrics{grid-template-columns:1fr}.staff-panel{padding:14px}.staff-workspace .staff-hero{padding:18px}}
</style></div>