<?php

namespace App\Http\Controllers;

use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\DB;

class StaffPayrollPdfController extends Controller
{
    private function data(int $runId): array
    {
        $run = DB::table('staff_payroll_runs')->find($runId);
        abort_unless($run, 404);
        $items = DB::table('staff_payroll_items')
            ->where('payroll_run_id', $runId)->orderBy('employee_name')->get();
        return compact('run', 'items');
    }

    public function slips(int $runId)
    {
        return Pdf::loadView('pdf.staff-payroll-slips', $this->data($runId))
            ->setPaper('a4', 'portrait')
            ->stream('slip-gaji-'.$runId.'.pdf');
    }

    public function receipt(int $runId)
    {
        return Pdf::loadView('pdf.staff-payroll-receipt', $this->data($runId))
            ->setPaper('a4', 'portrait')
            ->stream('tanda-terima-'.$runId.'.pdf');
    }
}
