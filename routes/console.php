<?php

use App\Models\User;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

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
