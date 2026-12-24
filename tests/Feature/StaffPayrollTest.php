<?php

use App\Livewire\Staff\Payroll;
use App\Models\User;
use App\Services\StaffPayroll;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

beforeEach(function () {
    $this->actingAs(User::factory()->create());
});

function payrollExampleEmployee(): int
{
    return DB::table('staff_employees')->insertGetId([
        'name' => 'Contoh Karyawan', 'department' => 'Packing',
        'active' => true, 'daily_rate' => 100000,
        'standard_minutes' => 480, 'hourly_rate' => 12500,
        'overtime_rate' => 15000,
        'created_at' => now(), 'updated_at' => now(),
    ]);
}

function payrollExampleAttendance(int $employeeId): void
{
    DB::table('staff_attendance')->insert([
        'employee_id' => $employeeId, 'work_date' => '2026-12-21',
        'status' => 'hadir', 'work_minutes' => 480, 'overtime_minutes' => 60,
        'daily_rate' => 100000, 'standard_minutes' => 480, 'hourly_rate' => 12500,
        'overtime_rate' => 15000, 'created_at' => now(), 'updated_at' => now(),
    ]);
}

it('calculates weekly pay with adjustments and saves immutable snapshots', function () {
    $id = payrollExampleEmployee();
    payrollExampleAttendance($id);
    DB::table('staff_payroll_adjustments')->insert([
        ['employee_id' => $id, 'period_start' => '2026-12-21', 'type' => 'premi', 'amount' => 20000, 'created_at' => now(), 'updated_at' => now()],
        ['employee_id' => $id, 'period_start' => '2026-12-21', 'type' => 'kasbon', 'amount' => 5000, 'created_at' => now(), 'updated_at' => now()],
    ]);

    $payroll = app(StaffPayroll::class);
    $preview = $payroll->preview('2026-12-21');
    expect($preview['gross'])->toBe(115000)
        ->and($preview['net'])->toBe(130000)
        ->and($preview['items'][0]['present_days'])->toBe(1);

    $run = $payroll->finalize('2026-12-21', auth()->id());
    $this->assertDatabaseHas('staff_payroll_items', [
        'payroll_run_id' => $run, 'employee_name' => 'Contoh Karyawan',
        'regular_amount' => 100000, 'overtime_amount' => 15000,
        'premi_amount' => 20000, 'deduction_amount' => 5000, 'net_amount' => 130000,
    ]);
    DB::table('staff_attendance')->where('employee_id', $id)->update(['work_minutes' => 60]);
    $this->assertDatabaseHas('staff_payroll_items', ['payroll_run_id' => $run, 'net_amount' => 130000]);
    expect(fn () => $payroll->finalize('2026-12-21', auth()->id()))->toThrow(ValidationException::class);
});

it('prevents negative salary finalization', function () {
    $id = payrollExampleEmployee();
    payrollExampleAttendance($id);
    DB::table('staff_payroll_adjustments')->insert([
        'employee_id' => $id, 'period_start' => '2026-12-21', 'type' => 'kasbon',
        'amount' => 200000, 'created_at' => now(), 'updated_at' => now(),
    ]);
    expect(fn () => app(StaffPayroll::class)->finalize('2026-12-21', auth()->id()))
        ->toThrow(ValidationException::class);
    $this->assertDatabaseCount('staff_payroll_runs', 0);
});

it('offers payroll and generates PDFs only for authenticated users', function () {
    $id = payrollExampleEmployee();
    payrollExampleAttendance($id);
    Livewire::test(Payroll::class)->set('weekStart', '2026-12-21')
        ->assertSee('Contoh Karyawan')->assertSee('115.000');
    $run = app(StaffPayroll::class)->finalize('2026-12-21', auth()->id());
    $this->get(route('staff.payroll.slips', $run))->assertOk()->assertHeader('content-type', 'application/pdf');
    $this->get(route('staff.payroll.receipt', $run))->assertOk()->assertHeader('content-type', 'application/pdf');
    auth()->logout();
    $this->get(route('staff.payroll'))->assertRedirect(route('login'));
    $this->get(route('staff.payroll.slips', $run))->assertRedirect(route('login'));
});
