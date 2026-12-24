<?php

namespace App\Livewire\Staff;

use App\Services\StaffPayroll;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Component;

class Payroll extends Component
{
    public string $weekStart = '';
    public string $employeeId = '';
    public string $type = 'premi';
    public string $amount = '';
    public string $note = '';
    public string $message = '';

    public function mount(): void
    {
        $this->weekStart = now('Asia/Jakarta')->startOfWeek()->toDateString();
    }

    public function addAdjustment(): void
    {
        $this->validate([
            'weekStart' => ['required', 'date_format:Y-m-d'],
            'employeeId' => ['required', 'integer', Rule::exists('staff_employees', 'id')],
            'type' => ['required', Rule::in(StaffPayroll::TYPES)],
            'amount' => ['required', 'integer', 'min:1', 'max:100000000'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);
        DB::transaction(function () {
            if (DB::table('staff_payroll_runs')->where('period_start', $this->weekStart)->exists()) {
                $this->addError('weekStart', 'Periode sudah difinalisasi.');
                return;
            }
            DB::table('staff_payroll_adjustments')->insert([
                'employee_id' => (int) $this->employeeId,
                'period_start' => $this->weekStart,
                'type' => $this->type,
                'amount' => (int) $this->amount,
                'note' => trim($this->note) ?: null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $this->reset('amount', 'note');
            $this->message = 'Penyesuaian gaji tersimpan.';
        });
    }

    public function removeAdjustment(int $id): void
    {
        DB::transaction(function () use ($id) {
            if (DB::table('staff_payroll_runs')->where('period_start', $this->weekStart)->exists()) {
                $this->addError('weekStart', 'Periode sudah difinalisasi.');
                return;
            }
            DB::table('staff_payroll_adjustments')->where('id', $id)
                ->where('period_start', $this->weekStart)->delete();
            $this->message = 'Penyesuaian dihapus.';
        });
    }

    public function finalize(StaffPayroll $payroll): void
    {
        $this->validate(['weekStart' => ['required', 'date_format:Y-m-d']]);
        $payroll->finalize($this->weekStart, Auth::id());
        $this->message = 'Payroll difinalisasi. Arsip dan PDF kini memakai snapshot tetap.';
    }

    public function render(StaffPayroll $payroll)
    {
        $this->validate(['weekStart' => ['required', 'date_format:Y-m-d']]);
        $preview = $payroll->preview($this->weekStart);
        $run = DB::table('staff_payroll_runs')->where('period_start', $this->weekStart)->first();
        $items = $run
            ? DB::table('staff_payroll_items')->where('payroll_run_id', $run->id)->orderBy('employee_name')->get()
            : collect($preview['items'])->map(fn ($i) => (object) $i);
        $employees = DB::table('staff_employees')->orderBy('name')->get();
        $adjustments = DB::table('staff_payroll_adjustments')
            ->join('staff_employees', 'staff_employees.id', '=', 'staff_payroll_adjustments.employee_id')
            ->where('staff_payroll_adjustments.period_start', $this->weekStart)
            ->select('staff_payroll_adjustments.*', 'staff_employees.name')
            ->orderByDesc('staff_payroll_adjustments.id')->get();
        $runs = DB::table('staff_payroll_runs')->orderByDesc('period_start')->limit(30)->get();
        return view('livewire.staff.payroll', compact('preview', 'run', 'items', 'employees', 'adjustments', 'runs'))
            ->layout('layouts.app');
    }
}
