<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StaffPayroll
{
    public const TYPES = ['premi', 'deposit', 'kasbon', 'tidak_masuk', 'kesalahan'];

    public function period(string $start): array
    {
        $from = CarbonImmutable::createFromFormat('!Y-m-d', $start);
        return [$from->toDateString(), $from->addDays(6)->toDateString()];
    }

    public function preview(string $start): array
    {
        [$from, $to] = $this->period($start);
        $attendance = DB::table('staff_attendance')
            ->join('staff_employees', 'staff_employees.id', '=', 'staff_attendance.employee_id')
            ->whereBetween('staff_attendance.work_date', [$from, $to])
            ->select('staff_attendance.*', 'staff_employees.name', 'staff_employees.department')
            ->orderBy('staff_employees.name')->get()->groupBy('employee_id');
        $adjustments = DB::table('staff_payroll_adjustments')
            ->where('period_start', $from)->get()->groupBy('employee_id');
        $employeeIds = $attendance->keys()->merge($adjustments->keys())->unique()->all();
        $employees = DB::table('staff_employees')->whereIn('id', $employeeIds)->get()->keyBy('id');
        $items = [];
        foreach ($employeeIds as $id) {
            $employee = $employees->get($id);
            if (!$employee) continue;
            $records = $attendance->get($id, collect());
            $regular = 0.0;
            $overtime = 0.0;
            foreach ($records as $row) {
                if ($row->status !== 'hadir') continue;
                $regular += $row->daily_rate !== null && $row->standard_minutes > 0
                    ? ($row->work_minutes * $row->daily_rate / $row->standard_minutes)
                    : ($row->work_minutes * $row->hourly_rate / 60);
                $overtime += $row->overtime_minutes * $row->overtime_rate / 60;
            }
            $regular = (int) round($regular);
            $overtime = (int) round($overtime);
            $lines = $adjustments->get($id, collect())->map(fn ($a) => [
                'type' => $a->type, 'amount' => (int) $a->amount, 'note' => $a->note,
            ])->values()->all();
            $premi = collect($lines)->where('type', 'premi')->sum('amount');
            $deductions = collect($lines)->where('type', '!=', 'premi')->sum('amount');
            $net = $regular + $overtime + $premi - $deductions;
            $items[] = [
                'employee_id' => (int) $id, 'employee_name' => $employee->name,
                'department' => $employee->department, 'present_days' => $records->where('status', 'hadir')->count(),
                'regular_amount' => $regular, 'overtime_amount' => $overtime,
                'premi_amount' => $premi, 'deduction_amount' => $deductions,
                'net_amount' => $net, 'adjustments' => $lines,
            ];
        }
        usort($items, fn ($a, $b) => strcmp($a['employee_name'], $b['employee_name']));
        return ['from' => $from, 'to' => $to, 'items' => $items,
            'gross' => array_sum(array_map(fn ($i) => $i['regular_amount'] + $i['overtime_amount'], $items)),
            'net' => array_sum(array_column($items, 'net_amount'))];
    }

    public function finalize(string $start, ?int $userId): int
    {
        return DB::transaction(function () use ($start, $userId) {
            [$from, $to] = $this->period($start);
            if (DB::table('staff_payroll_runs')->where('period_start', $from)->exists()) {
                throw ValidationException::withMessages(['weekStart' => 'Periode ini sudah difinalisasi.']);
            }
            $preview = $this->preview($from);
            if (count($preview['items']) === 0) {
                throw ValidationException::withMessages(['weekStart' => 'Belum ada data payroll untuk periode ini.']);
            }
            if (collect($preview['items'])->contains(fn ($i) => $i['net_amount'] < 0)) {
                throw ValidationException::withMessages(['weekStart' => 'Ada gaji negatif. Periksa potongan terlebih dahulu.']);
            }
            $runId = DB::table('staff_payroll_runs')->insertGetId([
                'period_start' => $from, 'period_end' => $to,
                'gross_total' => $preview['gross'],
                'adjustment_total' => $preview['net'] - $preview['gross'],
                'net_total' => $preview['net'], 'finalized_by' => $userId,
                'finalized_at' => now(), 'created_at' => now(), 'updated_at' => now(),
            ]);
            foreach ($preview['items'] as $item) {
                $item['payroll_run_id'] = $runId;
                $item['adjustments'] = json_encode($item['adjustments']);
                $item['created_at'] = now();
                $item['updated_at'] = now();
                DB::table('staff_payroll_items')->insert($item);
            }
            return $runId;
        });
    }
}
