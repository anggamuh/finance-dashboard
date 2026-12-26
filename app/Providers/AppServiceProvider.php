<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        foreach (['finance' => 'finance', 'outbound' => 'warehouse'] as $app => $role) {
            Gate::define($app, fn (User $user) => in_array($user->workspace_role, ['owner', 'super_admin', $role], true)
            );
        }

        URL::forceRootUrl(config('app.url'));
    }
}
