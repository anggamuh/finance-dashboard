<?php

use App\Http\Controllers\OutboundController;
use App\Models\User;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('workspace:role {email} {role}', function () {
    $user = User::where('email', $this->argument('email'))->first();
    $role = $this->argument('role');
    if (! $user || ! in_array($role, ['owner', 'super_admin', 'finance', 'warehouse', 'pending'], true)) {
        $this->error('Periksa akun dan peran (owner, super_admin, finance, warehouse, pending).');

        return 1;
    }

    $user->workspace_role = $role;
    $user->saveOrFail();
    $this->info("Akses {$user->email} diubah menjadi {$role}.");
})->purpose('Atur akses aplikasi untuk akun yang sudah terdaftar');

Artisan::command('outbound:drain', function () {
    $deadline = microtime(true) + 45;
    $count = 0;
    do {
        $days = DB::table('outbound_receipts')
            ->whereNull('result')->where('available_at', '<=', now())
            ->select('day')->groupBy('day')->orderByRaw('MIN(available_at)')->pluck('day');
        $progress = 0;
        foreach ($days as $day) {
            $progress += app(OutboundController::class)->drain($day);
            if (microtime(true) >= $deadline) {
                break;
            }
        }
        $count += $progress;
    } while ($progress && microtime(true) < $deadline);
    $this->info("Resi terkonfirmasi: {$count}");
})->purpose('Kirim antrean resi Outbound ke sumber penyimpanan');

Schedule::command('outbound:drain')->everyMinute()->withoutOverlapping(3);
