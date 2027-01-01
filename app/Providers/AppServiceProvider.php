<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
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
        Gate::define('angga', fn (User $user) =>
            \Illuminate\Support\Facades\Schema::hasTable('personal_workspace_roles')
            && \Illuminate\Support\Facades\DB::table('personal_workspace_roles')
                ->where('role', 'angga')->where('user_id', $user->getKey())->exists()
        );

        foreach (['finance' => 'finance', 'outbound' => 'warehouse'] as $app => $role) {
            Gate::define($app, fn (User $user) => in_array($user->workspace_role, ['owner', 'super_admin', $role], true)
            );
        }

        RateLimiter::for('outbound-sync', fn (Request $request) => [
            Limit::perMinute(120)->by('session:'.$request->session()->getId()),
            Limit::perMinute(600)->by('operator:'.$request->user()->id),
        ]);

        URL::forceRootUrl(config('app.url'));
    }
}
