<?php

namespace App\Providers;

use App\Models\AppSetting;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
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
        Carbon::setLocale(config('app.locale'));
        DB::prohibitDestructiveCommands($this->app->environment('production'));

        // 1. Gate untuk Admin Aplikasi
        Gate::define('admin_app', function (User $user) {
            return $user->role === 'admin_app';
        });

        // 2. Gate untuk Admin Lapangan
        Gate::define('admin_lap', function (User $user) {
            return $user->role === 'admin_lap';
        });

        // 3. Gate Gabungan Seluruh Admin (admin_app & admin_lap)
        Gate::define('admin', function (User $user) {
            return in_array($user->role, ['admin_app', 'admin_lap'], true);
        });

        // 4. Gate Otorisasi Pengelolaan Kendaraan (Termasuk Sakelar Toggle Driver)
        Gate::define('manage-vehicles', function (User $user) {
            // admin_app dan admin_lap selalu memiliki hak akses
            if (in_array($user->role, ['admin_app', 'admin_lap'], true)) {
                return true;
            }

            // driver hanya memiliki akses jika fitur sakelar bernilai true
            if ($user->role === 'driver') {
                return (bool) config('permissions.driver_can_manage_vehicles', false);
            }

            return false;
        });

        // 5. Gate Otorisasi Menu Statistik & Laporan (Kombinasi Role & User Khusus)
        Gate::define('view-statistics', function (User $user) {
            if ($user->role === 'admin_app') {
                return true;
            }

            $allowedRoles = AppSetting::getValue(
                'statistics_allowed_roles',
                config('permissions.statistics_allowed_roles', ['admin_app'])
            );

            if (in_array($user->role, (array) $allowedRoles, true)) {
                return true;
            }

            $allowedUserIds = array_map('intval', (array) AppSetting::getValue(
                'statistics_allowed_user_ids',
                config('permissions.statistics_allowed_user_ids', [])
            ));

            return in_array((int) $user->id, $allowedUserIds, true);
        });
    }
}