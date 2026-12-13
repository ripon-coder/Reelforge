<?php

namespace App\Providers;

use App\Http\Controllers\SettingsController;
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
        $settingsPath = SettingsController::settingsPath();
        if (is_file($settingsPath)) {
            $overrides = json_decode((string) file_get_contents($settingsPath), true);
            if (is_array($overrides)) {
                foreach ($overrides as $key => $value) {
                    config()->set($key, $value);
                }
            }
        }
    }
}
