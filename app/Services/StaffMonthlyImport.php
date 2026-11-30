<?php
namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StaffMonthlyImport
{
    private const STATUS = ['H'=>'hadir','S'=>'sakit','I'=>'izin','A'=>'alpa','C'=>'cuti','L'=>'libur'];

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['importText'=>$message]);
    }

    public function parse(string $text, string $month): array
    {
        $header = null;
        $result = [];
        $names = [];
        $daysInMonth = \Carbon\Carbon::createFromFormat('!Y-m', $month)->daysInMonth;
        foreach (preg_split('/\R/u', trim($text, "\r\n")) as $line) {
            if (trim($line)==='') continue;
            $line = trim($line, " \r\n");
            $cells = str_starts_with($line,'|')
                ? explode('|', substr($line,1,str_ends_with($line,'|')?-1:null))
                : (str_contains($line,"\t") ? explode("\t",$line) : str_getcsv($line,',','"',''));
            $cells = array_map(fn($v)=>trim(str_replace('**','',(string)$v)), $cells);
            if ($header===null) {
                $header = array_map(fn($v)=>mb_strtolower(ltrim($v, "\xEF\xBB\xBF")),$cells);
                $nonEmpty = array_filter($header,fn($v)=>$v!=='');
                if (count($nonEmpty)!==count(array_unique($nonEmpty))) $this->fail('Header memiliki kolom duplikat.');
                foreach (['nama karyawan','bagian','gaji harian','1'] as $required) {
                    if (!in_array($required,$header,true)) $this->fail('Kolom wajib: Nama Karyawan, Bagian, tanggal 1–31, Gaji Harian.');
                }
                continue;
            }
            if (count($cells) !== count($header)) $this->fail('Jumlah kolom berbeda dari header. Salin tabel lengkap termasuk sel kosong.');
            $row = [];
            foreach ($header as $i=>$key) if ($key!=='') $row[$key]=$cells[$i]??'';
            $name = $row['nama karyawan'];
            if ($name==='' || preg_match('/^:?-+:?$/',$name) || mb_strtolower($name)==='total') continue;
            $key = mb_strtolower($name);
            if (isset($names[$key])) $this->fail('Nama duplikat: '.$name);
            $names[$key]=true;
            $rawRate = preg_replace('/^rp\s*/i','',$row['gaji harian']);
            if (!preg_match('/^(?:[0-9]+|[0-9]{1,3}(?:[.,][0-9]{3})+)$/',$rawRate)) $this->fail('Gaji tidak valid: '.$name);
            $rate = (int)str_replace([',','.'],'',$rawRate);
            if ($rate>100000000 || mb_strlen($name)>255 || mb_strlen($row['bagian'])>255) $this->fail('Data melebihi batas: '.$name);
            $days=[];
            foreach ($row as $day=>$code) {
                if (!ctype_digit((string)$day) || (int)$day<1 || (int)$day>31 || $code==='') continue;
                $code=strtoupper($code);
                if ((int)$day>$daysInMonth || !isset(self::STATUS[$code])) $this->fail('Tanggal atau kode tidak valid: '.$name.' / '.$day);
                $days[(int)$day]=self::STATUS[$code];
            }
            $result[]=['name'=>$name,'department'=>$row['bagian'],'rate'=>$rate,'days'=>$days];
            if (count($result)>500) $this->fail('Maksimal 500 karyawan per import.');
        }
        if (!$result) $this->fail('Tidak ada data karyawan.');
        return $result;
    }

    public function save(array $rows,string $month,int $standard,int $overtime): array
    {
        return DB::transaction(function () use ($rows,$month,$standard,$overtime) {
            $created=0; $saved=0; $skipped=0;
            foreach ($rows as $row) {
                if ($row['rate'] * 60 / $standard > 4294967295) $this->fail('Tarif per jam melebihi batas: '.$row['name']);
                $matches=DB::table('staff_employees')->whereRaw('LOWER(name) = ?', [mb_strtolower($row['name'])])->lockForUpdate()->get();
                if ($matches->count()>1) $this->fail('Nama master ambigu: '.$row['name']);
                $e=$matches->first();
                if (!$e) {
                    $id=DB::table('staff_employees')->insertGetId([
                        'name'=>$row['name'],'department'=>$row['department'],'daily_rate'=>$row['rate'],
                        'standard_minutes'=>$standard,'hourly_rate'=>(int)round($row['rate']*60/$standard),
                        'overtime_rate'=>$overtime,'active'=>true,'created_at'=>now(),'updated_at'=>now()
                    ]);
                    $created++;
                } else {
                    $id=$e->id;
                    if (!$e->active) $this->fail('Karyawan nonaktif: '.$row['name']);
                    if ($e->daily_rate !== null && (int)$e->daily_rate !== $row['rate']) $this->fail('Gaji master berbeda: '.$row['name'].'. Periksa master terlebih dahulu.');
                    if ($e->standard_minutes !== null && (int)$e->standard_minutes !== $standard) $this->fail('Standar kerja berbeda: '.$row['name']);
                    DB::table('staff_employees')->where('id',$id)->update([
                        'department'=>$row['department'],'daily_rate'=>$row['rate'],'standard_minutes'=>$standard,
                        'hourly_rate'=>(int)round($row['rate']*60/$standard),'updated_at'=>now()
                    ]);
                }
                foreach ($row['days'] as $day=>$status) {
                    $date=sprintf('%s-%02d',$month,$day);
                    if (DB::table('staff_attendance')->where('employee_id',$id)->where('work_date',$date)->exists()) { $skipped++; continue; }
                    DB::table('staff_attendance')->insert([
                        'employee_id'=>$id,'work_date'=>$date,'status'=>$status,'work_minutes'=>$status==='hadir'?$standard:0,
                        'overtime_minutes'=>0,'daily_rate'=>$row['rate'],'standard_minutes'=>$standard,
                        'hourly_rate'=>(int)round($row['rate']*60/$standard),'overtime_rate'=>$e->overtime_rate??$overtime,
                        'note'=>'Import absensi bulanan','created_at'=>now(),'updated_at'=>now()
                    ]);
                    $saved++;
                }
            }
            return compact('created','saved','skipped');
        });
    }
}