<div class="space-y-6 text-gray-800 dark:text-white">
    <div><h1 class="text-2xl font-bold sm:text-3xl">Kepegawaian</h1><p class="text-gray-500">Absensi manual dan estimasi gaji mingguan</p></div>
    @if($message)<p role="status" class="text-emerald-600">{{ $message }}</p>@endif
    @if($errors->any())<div role="alert" class="text-red-500">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
    <section class="bg-white dark:bg-gray-800 rounded-xl shadow-sm p-4 sm:p-6 space-y-4">
        <h2 class="font-bold text-lg">Import absensi bulanan</h2>
        <p class="text-sm text-gray-500">Salin tabel Excel (termasuk judul kolom) atau tabel Markdown, lalu tempel di bawah. H = hadir, S = sakit, I = izin, A = alpa, C = cuti, L = libur. Sel kosong diabaikan; absensi yang sudah tersimpan tidak ditimpa.</p>
        <form wire:submit.prevent="importMonthly" novalidate class="space-y-3">
            <div class="grid gap-3 sm:grid-cols-3">
                <label>Bulan<input type="month" wire:model="importMonth" required class="w-full rounded-lg border dark:bg-gray-900"></label>
                <label>Standar kerja (menit/hari)<input type="number" min="1" max="1440" wire:model="importStandard" required class="w-full rounded-lg border dark:bg-gray-900"></label>
                <label>Tarif lembur karyawan baru (Rp/jam)<input type="number" min="0" wire:model="importOvertime" required class="w-full rounded-lg border dark:bg-gray-900"></label>
            </div>
            <textarea wire:model="importText" rows="8" required maxlength="300000" class="w-full rounded-lg border dark:bg-gray-900 font-mono text-sm" placeholder="Tempel tabel beserta header Nama Karyawan, Bagian, 1, 2, ..., Gaji Harian"></textarea>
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
    <section class="bg-white dark:bg-gray-800 rounded-xl shadow-sm p-4 sm:p-6 space-y-4">
        <h2 class="font-bold text-lg">Data karyawan</h2>
        @error('deleteEmployee')<p role="alert" class="text-red-600">{{ $message }}</p>@enderror
        <form wire:submit="saveEmployee" class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4 items-end">
            <label>Nama<input wire:model="name" class="w-full rounded-lg border dark:bg-gray-900" required></label>
            <label>Bagian<input wire:model="department" class="w-full rounded-lg border dark:bg-gray-900"></label>
            <label>Gaji / hari (Rp)<input type="number" min="0" wire:model="dailyRate" class="w-full rounded-lg border dark:bg-gray-900" required></label>
            <label>Standar kerja (menit/hari)<input type="number" min="1" max="1440" wire:model="standardMinutes" class="w-full rounded-lg border dark:bg-gray-900" required><small class="text-gray-500">8 jam = 480 menit</small></label>
            <label>Lembur / jam (Rp)<input type="number" min="0" wire:model="overtimeRate" class="w-full rounded-lg border dark:bg-gray-900" required></label>
            <button class="app-btn-primary" wire:loading.attr="disabled">{{ $editingId ? 'Update' : 'Tambah karyawan' }}</button>
        </form>
        <div class="overflow-x-auto"><table class="w-full text-sm text-left"><thead><tr><th>Nama</th><th>Bagian</th><th>Gaji/hari</th><th>Standar kerja</th><th>Lembur/jam</th><th>Aksi</th></tr></thead><tbody>
        @foreach($employees as $e)<tr wire:key="employee-{{ $e->id }}" class="border-b dark:border-gray-700"><td class="py-3">{{ $e->name }} {{ $e->active ? '' : '(Nonaktif)' }}</td><td>{{ $e->department ?? '-' }}</td><td>Rp {{ number_format($e->daily_rate ?? $e->hourly_rate * 8,0,',','.') }} @if($e->daily_rate === null)<small>(estimasi lama)</small>@endif</td><td>{{ number_format(($e->standard_minutes ?? 480)/60,2,',','.') }} jam</td><td>Rp {{ number_format($e->overtime_rate,0,',','.') }}</td><td><button type="button" wire:click="editEmployee({{ $e->id }})" class="text-emerald-600 mr-3">Edit</button><button type="button" wire:confirm="Perubahan status akan memuat ulang absensi." wire:click="toggleEmployee({{ $e->id }})">{{ $e->active ? 'Nonaktifkan' : 'Aktifkan' }}</button><button type="button" wire:click="deleteEmployee({{ $e->id }})" wire:confirm="Hapus karyawan ini secara permanen? Karyawan dengan riwayat absensi tidak dapat dihapus." wire:loading.attr="disabled" class="ml-3 text-red-600">Hapus</button></td></tr>@endforeach
        </tbody></table></div>
    </section>
    <section class="bg-white dark:bg-gray-800 rounded-xl shadow-sm p-4 sm:p-6 space-y-4">
        <h2 class="font-bold text-lg">Absensi harian</h2>
        <div class="flex flex-wrap gap-3"><label>Tanggal <input type="date" wire:model.live="date" class="rounded-lg border dark:bg-gray-900"></label><button type="button" wire:click="markAllPresent" class="app-btn-secondary">Tandai hadir (belum diisi)</button></div>
        <p class="text-sm text-gray-500">Masukkan menit kerja reguler dan lembur secara terpisah. Status kosong tidak disimpan. Simpan sebelum mengganti tanggal.</p>
        <form wire:submit="saveDay">
        <div class="overflow-x-auto"><table class="w-full min-w-[720px] text-sm text-left"><thead><tr><th>Nama</th><th>Status</th><th>Menit kerja</th><th>Menit lembur</th><th>Catatan</th><th>Aksi</th></tr></thead><tbody>
        @forelse($rows as $id=>$row)
        <tr wire:key="day-{{ $date }}-{{ $id }}" class="border-b dark:border-gray-700">
        <td class="py-3">{{ $employees->firstWhere('id',$id)->name ?? '-' }}</td>
        <td><select wire:model="rows.{{ $id }}.status" class="rounded-lg border dark:bg-gray-900"><option value="">Belum diisi</option>@foreach(['hadir','izin','sakit','alpa','cuti','libur'] as $status)<option value="{{ $status }}">{{ ucfirst($status) }}</option>@endforeach</select></td>
        <td><input aria-label="Menit kerja" type="number" min="0" max="1440" wire:model="rows.{{ $id }}.work_minutes" class="w-28 rounded-lg border dark:bg-gray-900"></td>
        <td><input aria-label="Menit lembur" type="number" min="0" max="1440" wire:model="rows.{{ $id }}.overtime_minutes" class="w-28 rounded-lg border dark:bg-gray-900"></td>
        <td><input aria-label="Catatan" wire:model="rows.{{ $id }}.note" maxlength="255" class="rounded-lg border dark:bg-gray-900"></td><td>@if(in_array($id,$savedIds))<button type="button" wire:click="deleteAttendance({{ $id }}, '{{ $date }}')" wire:confirm="Hapus absensi pada tanggal ini? Rekap gaji akan berubah." wire:loading.attr="disabled" class="text-red-600">Hapus</button>@endif</td></tr>
        @empty<tr><td colspan="6" class="py-6">Belum ada karyawan aktif.</td></tr>@endforelse
        </tbody></table></div>
        <button class="app-btn-primary mt-4" wire:loading.attr="disabled">Simpan absensi</button>
        </form>
    </section>
    <section class="bg-white dark:bg-gray-800 rounded-xl shadow-sm p-4 sm:p-6 space-y-4">
        <h2 class="font-bold text-lg">Rekap gaji 7 hari</h2>
        <label>Awal periode <input type="date" wire:model.live="weekStart" class="rounded-lg border dark:bg-gray-900"></label>
        @if($end)<p class="text-sm text-gray-500">Sampai {{ $end }} • Gaji harian × menit kerja / standar menit + lembur. Data lama tetap memakai tarif per jam tersimpan. Belum merupakan pembayaran atau transaksi.</p>@endif
        <div class="overflow-x-auto"><table class="w-full min-w-[600px] text-sm text-left"><thead><tr><th>Nama</th><th>Hadir</th><th>Jam reguler</th><th>Jam lembur</th><th>Estimasi gaji</th></tr></thead><tbody>
        @forelse($summary as $s)<tr class="border-b dark:border-gray-700"><td class="py-3">{{ $s->name }}</td><td>{{ $s->present_days }}</td><td>{{ number_format($s->minutes/60,2,',','.') }}</td><td>{{ number_format($s->overtime/60,2,',','.') }}</td><td>Rp {{ number_format($s->total,0,',','.') }}</td></tr>
        @empty<tr><td colspan="5" class="py-6">Belum ada absensi pada periode ini.</td></tr>@endforelse
        </tbody></table></div>
        <p class="font-semibold">Total estimasi: Rp {{ number_format($summary->sum(fn($s)=>round($s->total)),0,',','.') }}</p>
    </section>
</div>