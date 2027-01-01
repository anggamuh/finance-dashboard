<?php

use App\Http\Controllers\ReportPdfController;
use App\Http\Controllers\OutboundController;
use App\Livewire\Accounts\Index as AccountIndex;
use App\Livewire\Accurate\Index as AccurateIndex;
use App\Livewire\Closing\Index as ClosingIndex;
use App\Livewire\Dashboard\Index;
use App\Livewire\InternalOperationalCosts\Index as InternalOperationalCostIndex;
use App\Livewire\Reports\OperatingExpense;
use App\Livewire\Reports\BankLedgerReport;
use App\Livewire\Reports\OperatingExpenseDetail;
use App\Livewire\Revenues\Index as RevenueIndex;
use App\Livewire\TestUpload;
use App\Http\Controllers\InternalOperationalCostInvoiceController;
use App\Livewire\Transactions\Create as CreateTransaction;
use App\Livewire\Transactions\Edit as EditTransaction;
use App\Livewire\Transactions\Index as TransactionIndex;
use App\Livewire\Upload\Index as UploadIndex;
use App\Livewire\CashBook\Index as CashBookIndex;
use App\Livewire\BankLedger\Index as BankLedgerIndex;
use App\Livewire\Reconciliation\Index as ReconciliationIndex;
use App\Livewire\FinanceAi\Index as FinanceAiIndex;
use Illuminate\Auth\Middleware\Authenticate;
use Illuminate\Support\Facades\Route;

Route::view('/', 'welcome')->name('welcome');

Route::middleware([Authenticate::class])->group(function () {
    Route::middleware('can:angga')->group(function () {
        Route::get('/angga', [\App\Http\Controllers\AnggaController::class, 'show'])->name('angga');
        Route::post('/angga/sync', [\App\Http\Controllers\AnggaController::class, 'save'])
            ->middleware('throttle:60,1')->name('angga.sync');
    });
    Route::view('/workspace', 'workspace')->name('workspace');
    Route::prefix('outbound')->middleware('can:outbound')->name('outbound.')->group(function () {
        Route::redirect('/', '/outbound/dashboard');
        Route::get('/reports/{month}', [OutboundController::class, 'report'])->name('report');
        Route::post('/sync', [OutboundController::class, 'sync'])->middleware('throttle:outbound-sync')->name('sync');
        Route::post('/import', [OutboundController::class, 'import'])->middleware('throttle:10,1')->name('import');
        Route::view('/{page}', 'outbound')
            ->whereIn('page', ['dashboard', 'scanner', 'history', 'monitoring', 'closing', 'reports', 'settings'])
            ->name('page');
    });
});

Route::middleware([Authenticate::class, 'can:finance'])->group(function () {
    Route::redirect('/finance/dashboard', '/dashboard');
    Route::redirect('/finance/payroll', '/staff/payroll');
    Route::redirect('/finance/attendance', '/staff');

    Route::match(['get', 'post'], '/marketplace/reconciliation', \App\Http\Controllers\FinkamiReconciliationController::class)->middleware('throttle:6,1')->name('finkami.reconciliation');
    Route::get('/marketplace', \App\Http\Controllers\FinkamiMonitorController::class)->middleware('throttle:12,1')->name('finkami.index');

    Route::get('/staff', \App\Livewire\Staff\Index::class)->name('staff.index');
    Route::get('/staff/payroll', \App\Livewire\Staff\Payroll::class)->name('staff.payroll');
    Route::get('/staff/payroll/{runId}/slips', [\App\Http\Controllers\StaffPayrollPdfController::class, 'slips'])->whereNumber('runId')->name('staff.payroll.slips');
    Route::get('/staff/payroll/{runId}/receipt', [\App\Http\Controllers\StaffPayrollPdfController::class, 'receipt'])->whereNumber('runId')->name('staff.payroll.receipt');

    Route::get('/dashboard', Index::class)
        ->name('dashboard');
    Route::get('/upload', UploadIndex::class)
        ->name('upload');
    Route::get('/test-upload', TestUpload::class);
    Route::get('/accounts', AccountIndex::class)
        ->name('accounts');
    Route::get('/reports/operating-expense', OperatingExpense::class)
        ->name('reports.operating-expense');
    Route::get('/reports/operating-expense/pdf', [ReportPdfController::class, 'operatingExpense'])
        ->name('reports.operating-expense.pdf');
    Route::get('/reports/operating-expense-detail', OperatingExpenseDetail::class)
        ->name('reports.operating-expense-detail');
    Route::get('/reports/operating-expense-detail/pdf', [ReportPdfController::class, 'operatingExpenseDetail'])
        ->name('reports.operating-expense-detail.pdf');
    Route::get('/transactions', TransactionIndex::class)
        ->name('transactions');
    Route::get('/transactions/create', CreateTransaction::class)
        ->name('transactions.create');
    Route::get('/transactions/{transaction}/edit', EditTransaction::class)
        ->name('transactions.edit');
    Route::view('profile', 'profile')
        ->name('profile');
    Route::get('/accurate', AccurateIndex::class)
        ->name('accurate');
    Route::get('/buku-besar', App\Livewire\Ledger\Index::class)->name('ledger.index');
    Route::get('/reconciliation', ReconciliationIndex::class)->name('reconciliation.index');
    Route::get('/finance-ai', FinanceAiIndex::class)->name('finance-ai.index');
    Route::get('/finance-ai/reports/{report}', [\App\Http\Controllers\FinanceAiReportController::class, 'show'])->name('finance-ai.report');
    Route::get('/reports/kas-bank', BankLedgerReport::class)->name('reports.bank-ledger');
    Route::get('/kas-bank', BankLedgerIndex::class)->name('bank-ledger.index');
    Route::get('/buku-kas', CashBookIndex::class)
    ->name('cash-book');
    Route::get('/internal-operational-costs', InternalOperationalCostIndex::class)
        ->name('internal-operational-costs');
    Route::get('/revenues', RevenueIndex::class)
        ->name('revenues');
    Route::get('/closing', ClosingIndex::class)
        ->name('closing');
    Route::get('/proofs/{path}', [\App\Http\Controllers\ProofFileController::class, 'show'])
    ->where('path', '.*')
    ->name('proofs.show');
    Route::get('/internal-operational-costs/{cost}/invoice', [InternalOperationalCostInvoiceController::class, 'show'])
    ->name('internal-operational-costs.invoice');
        

});

require __DIR__.'/auth.php';
