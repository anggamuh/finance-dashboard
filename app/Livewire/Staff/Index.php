<?php
namespace App\Livewire\Staff;
use Livewire\Component;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Livewire\Attributes\Locked;

class Index extends Component
{
    public $date;
    public $weekStart;
    public $rows = [];
    public $name = '';
    public $dailyRate = '';
    public $standardMinutes = 480;
    public $overtimeRate = '';
    #[Locked]
    public $editingId = null;
    public $message = '';
    public $department = '';
    public $importText = '';
    public $importMonth = '';
    public $importStandard = 480;
    public $importOvertime = 0;
    public $importConfirmed = false;
    public $importFeedback = '';
    public $employeeSearch = '';
    #[Locked]
    public $loadedDate;
    public function cancelEmployee(): void {
        $this->reset('name','department','dailyRate','standardMinutes','overtimeRate','editingId');
        $this->resetErrorBag();
    }
    public function importMonthly(): void {
        $this->importFeedback = '';
        $this->resetErrorBag();
        $this->validate(['importText'=>'required|string|max:300000','importMonth'=>'required|date_format:Y-m','importStandard'=>'required|integer|min:1|max:1440','importOvertime'=>'required|integer|min:0|max:100000000','importConfirmed'=>'accepted'], ['importMonth.required'=>'Pilih bulan absensi terlebih dahulu.', 'importMonth.date_format'=>'Format bulan harus YYYY-MM.', 'importText.required'=>'Tempel tabel absensi terlebih dahulu.', 'importConfirmed.accepted'=>'Centang konfirmasi sebelum import.']);
        $service=app(\App\Services\StaffMonthlyImport::class);
        $rows=$service->parse($this->importText,$this->importMonth);
        try {
            $result=$service->save($rows,$this->importMonth,(int)$this->importStandard,(int)$this->importOvertime);
        } catch (\Illuminate\Database\QueryException $e) {
            report($e);
            $this->addError('importText','Database gagal menyimpan import. Tidak ada perubahan yang disimpan. Hubungi admin untuk memeriksa log.');
            return;
        }
        $this->message='Import berhasil: '.$result['created'].' karyawan baru, '.$result['saved'].' absensi, '.$result['skipped'].' data lama dilewati.';
        $this->importFeedback=$this->message;
        $this->date=$this->importMonth.'-01'; $this->weekStart=$this->date;
        $this->reset('importText','importConfirmed'); $this->loadDay();
    }
    public function mount(): void {
        $this->date = now('Asia/Jakarta')->toDateString();
        $this->weekStart = $this->date;
        $this->importMonth = substr($this->date,0,7);
        $this->loadDay();
    }
    public function updatedDate(): void { $this->loadDay(); }
    public function loadDay(): void {
        $this->validate(['date'=>'required|date_format:Y-m-d']);
        $this->loadedDate = $this->date;
        $saved = DB::table('staff_attendance')->where('work_date',$this->date)->get()->keyBy('employee_id');
        $this->rows = [];
        foreach (DB::table('staff_employees')->where(fn($q)=>$q->where('active',true)->orWhereIn('id',$saved->keys()->all()))->orderBy('name')->get() as $e) {
            $a = $saved->get($e->id);
            $this->rows[$e->id] = ['status'=>$a->status ?? '', 'work_minutes'=>$a->work_minutes ?? 0,'overtime_minutes'=>$a->overtime_minutes ?? 0,'note'=>$a->note ?? ''];
        }
    }
    public function editEmployee(int $id): void {
        $e = DB::table('staff_employees')->find($id);
        abort_unless($e,404);
        $this->editingId=$id; $this->name=$e->name; $this->department=$e->department ?? ''; $this->dailyRate=$e->daily_rate ?? $e->hourly_rate * 8; $this->standardMinutes=$e->standard_minutes ?? 480; $this->overtimeRate=$e->overtime_rate;
    }
    public function saveEmployee(): void {
        $this->name = trim((string)$this->name);
        $this->validate(['name'=>'required|string|max:255','department'=>'nullable|string|max:255','dailyRate'=>'required|integer|min:0|max:100000000','standardMinutes'=>'required|integer|min:1|max:1440','overtimeRate'=>'required|integer|min:0|max:100000000']);
        if (DB::table('staff_employees')->whereRaw('LOWER(name) = ?', [mb_strtolower($this->name)])->when($this->editingId,fn($q)=>$q->where('id','!=',$this->editingId))->exists()) {
            $this->addError('name','Nama karyawan sudah terdaftar. Gunakan nama yang unik.'); return;
        }
        if ($this->dailyRate * 60 / $this->standardMinutes > 4294967295) { $this->addError('dailyRate','Tarif per jam melebihi batas penyimpanan.'); return; }
        $data=['name'=>$this->name,'department'=>$this->department,'daily_rate'=>$this->dailyRate,'standard_minutes'=>$this->standardMinutes,'hourly_rate'=>(int)round($this->dailyRate * 60 / $this->standardMinutes),'overtime_rate'=>$this->overtimeRate,'updated_at'=>now()];
        if ($this->editingId) DB::table('staff_employees')->where('id',$this->editingId)->update($data);
        else DB::table('staff_employees')->insert($data+['active'=>true,'created_at'=>now()]);
        $this->reset('name','department','dailyRate','standardMinutes','overtimeRate','editingId');
        $this->loadDay(); $this->message='Karyawan disimpan.';
    }
    public function deleteEmployee(int $id): void {
        $this->resetErrorBag();
        DB::transaction(function () use ($id) {
            $employee = DB::table('staff_employees')->where('id',$id)->lockForUpdate()->first();
            abort_unless($employee,404);
            if (DB::table('staff_attendance')->where('employee_id',$id)->exists()) {
                throw \Illuminate\Validation\ValidationException::withMessages(['deleteEmployee'=>'Karyawan memiliki riwayat absensi. Nonaktifkan karyawan untuk mempertahankan riwayat gaji.']);
            }
            DB::table('staff_employees')->where('id',$id)->delete();
        });
        if ((int)$this->editingId === $id) $this->reset('name','department','dailyRate','standardMinutes','overtimeRate','editingId');
        unset($this->rows[$id]);
        $this->message='Karyawan berhasil dihapus.';
    }
    public function deleteAttendance(int $id, string $date): void {
        $this->resetErrorBag();
        $this->validate(['date'=>'required|date_format:Y-m-d']);
        abort_unless($date === $this->date && $date === $this->loadedDate,422);
        $deleted = DB::table('staff_attendance')->where('employee_id',$id)->where('work_date',$date)->delete();
        if (DB::table('staff_employees')->where('id',$id)->where('active',true)->exists()) {
            $this->rows[$id]=['status'=>'','work_minutes'=>0,'overtime_minutes'=>0,'note'=>''];
        } else unset($this->rows[$id]);
        $this->message=$deleted ? 'Absensi berhasil dihapus. Rekap gaji diperbarui.' : 'Tidak ada absensi tersimpan pada tanggal ini.';
    }
    public function toggleEmployee(int $id): void {
        DB::table('staff_employees')->where('id',$id)->update(['active'=>DB::raw('NOT active'),'updated_at'=>now()]);
        $this->loadDay();
    }
    public function markAllPresent(): void {
        $standards=DB::table('staff_employees')->whereIn('id',array_keys($this->rows))->pluck('standard_minutes','id');
        foreach ($this->rows as $id=>&$row) {
            if (empty($row['status'])) {
                $row['status']='hadir';
                $row['work_minutes']=$standards[$id] ?? 480;
            }
        }
        unset($row);
    }
    public function saveDay(): void {
        $this->validate(['date'=>'required|date_format:Y-m-d','rows'=>'array','rows.*.status'=>'nullable|in:hadir,izin,sakit,alpa,cuti,libur','rows.*.work_minutes'=>'required|integer|min:0|max:1440','rows.*.overtime_minutes'=>'required|integer|min:0|max:1440','rows.*.note'=>'nullable|string|max:255']);
        if ($this->loadedDate !== $this->date) { $this->addError('date','Muat ulang tanggal sebelum menyimpan.'); return; }
        DB::transaction(function () {
            foreach ($this->rows as $id=>$row) {
                if (empty($row['status'])) continue;
                $e=DB::table('staff_employees')->where('id',$id)->lockForUpdate()->first();
                abort_unless($e,422);
                $existing=DB::table('staff_attendance')->where('employee_id',$id)->where('work_date',$this->date)->first();
                abort_unless($e->active || $existing,422);
                $present=$row['status']==='hadir';
                if ($present && ((int)$row['work_minutes']+(int)$row['overtime_minutes']>1440 || (int)$row['work_minutes']===0)) throw \Illuminate\Validation\ValidationException::withMessages(["rows.$id.work_minutes"=>'Jam kerja wajib diisi dan total maksimal 24 jam.']);
                DB::table('staff_attendance')->upsert([[
                    'employee_id'=>$id,'work_date'=>$this->date,'status'=>$row['status'],
                    'work_minutes'=>$present?(int)$row['work_minutes']:0,'overtime_minutes'=>$present?(int)$row['overtime_minutes']:0,
                    'daily_rate'=>$existing ? $existing->daily_rate : $e->daily_rate,'standard_minutes'=>$existing ? $existing->standard_minutes : $e->standard_minutes,
                    'hourly_rate'=>$existing->hourly_rate ?? $e->hourly_rate,'overtime_rate'=>$existing->overtime_rate ?? $e->overtime_rate,
                    'note'=>$row['note'] ?? null,'created_at'=>now(),'updated_at'=>now()
                ]],['employee_id','work_date'],['status','work_minutes','overtime_minutes','note','updated_at']);
            }
        });
        $this->loadDay(); $this->message='Absensi disimpan.';
    }
    public function render() {
        $employees=DB::table('staff_employees')->orderBy('name')->get();
        $savedIds=DB::table('staff_attendance')->where('work_date',$this->loadedDate)->pluck('employee_id')->all();
        $visibleEmployees=$employees->filter(fn($e)=>$this->employeeSearch === '' || str_contains(mb_strtolower($e->name.' '.($e->department??'')),mb_strtolower((string)$this->employeeSearch)));
        $summary=collect();
        $end=null;
        if (!Validator::make(['week'=>$this->weekStart],['week'=>'required|date_format:Y-m-d'])->fails()) {
            $end=\Carbon\Carbon::parse($this->weekStart)->addDays(6)->toDateString();
            $summary=DB::table('staff_attendance')->join('staff_employees','staff_employees.id','=','staff_attendance.employee_id')->whereBetween('staff_attendance.work_date',[$this->weekStart,$end])->select('staff_employees.id','staff_employees.name')->selectRaw("SUM(CASE WHEN staff_attendance.status = 'hadir' THEN 1 ELSE 0 END) AS present_days, SUM(staff_attendance.work_minutes) AS minutes, SUM(staff_attendance.overtime_minutes) AS overtime, SUM(CASE WHEN staff_attendance.daily_rate IS NOT NULL AND staff_attendance.standard_minutes > 0 THEN staff_attendance.work_minutes * 1.0 * staff_attendance.daily_rate / staff_attendance.standard_minutes ELSE staff_attendance.work_minutes * 1.0 * staff_attendance.hourly_rate / 60 END + staff_attendance.overtime_minutes * 1.0 * staff_attendance.overtime_rate / 60) AS total")->groupBy('staff_employees.id','staff_employees.name')->orderBy('staff_employees.name')->get();
        }
        return view('livewire.staff.index',compact('employees','visibleEmployees','summary','end','savedIds'))->layout('layouts.app');
    }
}