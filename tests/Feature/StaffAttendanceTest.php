<?php

use App\Livewire\Staff\Index;
use App\Models\User;
use App\Services\StaffMonthlyImport;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

beforeEach(function () {
    $this->actingAs(User::factory()->create());
});

function staffImportFixture(): string
{
    return "| Nama Karyawan | Bagian | 1 | 2 | 3 | Gaji Harian |\n| --- | --- | --- | --- | --- | --- |\n| Contoh | Admin | H | | C | Rp100,000 |";
}

it('imports attendance, ignores blank dates and preserves existing rows', function () {
    $service = app(StaffMonthlyImport::class);
    $rows = $service->parse(staffImportFixture(), '2026-11');
    expect($service->save($rows, '2026-11', 480, 15000))->toBe(['created'=>1,'saved'=>2,'skipped'=>0]);
    $this->assertDatabaseHas('staff_attendance', ['work_date'=>'2026-11-01','work_minutes'=>480,'daily_rate'=>100000]);
    $this->assertDatabaseMissing('staff_attendance', ['work_date'=>'2026-11-02']);
    $this->assertDatabaseHas('staff_attendance', ['work_date'=>'2026-11-03','status'=>'cuti','work_minutes'=>0]);
    DB::table('staff_attendance')->where('work_date','2026-11-01')->update(['work_minutes'=>240]);
    expect($service->save($rows, '2026-11', 480, 15000))->toBe(['created'=>0,'saved'=>0,'skipped'=>2]);
    $this->assertDatabaseHas('staff_attendance', ['work_date'=>'2026-11-01','work_minutes'=>240]);
});

it('rejects shifted import columns', function () {
    app(StaffMonthlyImport::class)->parse("Nama Karyawan\tBagian\t1\t2\tGaji Harian\nContoh\tAdmin\tH\t100000", '2026-11');
})->throws(ValidationException::class);

it('rejects dates outside the selected month', function () {
    app(StaffMonthlyImport::class)->parse("Nama Karyawan\tBagian\t1\t31\tGaji Harian\nContoh\tAdmin\tH\tH\t100000", '2026-11');
})->throws(ValidationException::class);

it('fills standard minutes for bulk attendance and calculates prorated historical pay', function () {
    $id=DB::table('staff_employees')->insertGetId(['name'=>'Contoh','department'=>'Admin','active'=>true,'daily_rate'=>100000,'standard_minutes'=>480,'hourly_rate'=>12500,'overtime_rate'=>15000]);
    $component=Livewire::test(Index::class)->set('date','2026-11-01')->set('weekStart','2026-11-01')
        ->call('markAllPresent')->assertSet("rows.$id.work_minutes",480)
        ->set("rows.$id.work_minutes",240)->set("rows.$id.overtime_minutes",60)->call('saveDay')->assertHasNoErrors()
        ->assertSee('65.000');
    DB::table('staff_employees')->where('id',$id)->update(['daily_rate'=>200000,'hourly_rate'=>25000]);
    $component->call('loadDay')->assertSee('65.000')->call('deleteEmployee',$id)->assertHasErrors('deleteEmployee');
    $component->call('deleteAttendance',$id,'2026-11-01')->assertHasNoErrors();
    $this->assertDatabaseMissing('staff_attendance',['employee_id'=>$id,'work_date'=>'2026-11-01']);
    $component->call('deleteEmployee',$id)->assertHasNoErrors();
    $this->assertDatabaseMissing('staff_employees',['id'=>$id]);
});

it('rejects duplicate employee names', function () {
    DB::table('staff_employees')->insert(['name'=>'Contoh','active'=>true,'hourly_rate'=>12500,'overtime_rate'=>0]);
    Livewire::test(Index::class)->set('name',' contoh ')->set('dailyRate',100000)->set('overtimeRate',0)->call('saveEmployee')->assertHasErrors('name');
    $this->assertDatabaseCount('staff_employees',1);
});
