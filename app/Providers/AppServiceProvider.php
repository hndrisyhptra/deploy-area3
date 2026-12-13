<?php

namespace App\Providers;

use App\Console\DevelopmentServeCommand;
use App\Console\PreventFrozenMigrations;
use App\Services\ApprovalCenterService;
use App\Services\AdminTifAreaScope;
use App\Services\DatabaseSchemaInspector;
use Illuminate\Console\Events\CommandStarting;
use Illuminate\Foundation\Console\ServeCommand;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(DatabaseSchemaInspector::class);
        $this->app->scoped(AdminTifAreaScope::class);

        // Satu instance per request menjaga perhitungan badge desktop/mobile
        // memakai cache antrean yang sama.
        $this->app->singleton(ApprovalCenterService::class);

        if ($this->app->runningInConsole()) {
            $this->app->extend(ServeCommand::class, fn () => new DevelopmentServeCommand);
        }
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            Event::listen(CommandStarting::class, PreventFrozenMigrations::class);
        }

        if (app()->environment('production')) {
            URL::forceScheme('https');
        }

        View::composer([
            'admin.components.sidebar',
            'admin.components.sidebar-mobile',
        ], function ($view): void {
            $user = auth()->user();
            $count = $user?->role === 'admin'
                ? app(ApprovalCenterService::class)->pendingCountForAdmin((int) $user->id_user, $user)
                : 0;

            $view->with('adminApprovalInboxCount', $count);
        });
    }
}
