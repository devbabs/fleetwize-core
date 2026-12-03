<?php

use App\Console\Commands\AggregateDriverScores;
use App\Console\Commands\BackfillTripAddresses;
use App\Console\Commands\CalculateTripScores;
use App\Console\Commands\CheckDocumentExpiries;
use App\Console\Commands\CheckMaintenanceSchedules;
use App\Console\Commands\SendTrackerCommand;
use App\Console\Commands\SyncVehicleEvents;
use App\Console\Commands\SyncVehicleRoutes;
use App\Console\Commands\SyncVehicleTrips;
use App\Http\Middleware\EnsureCompanyPermission;
use App\Http\Middleware\EnsureCompanyTenant;
use App\Http\Middleware\EnsureUserIsAdmin;
use App\Http\Middleware\EnsureUserIsAgent;
use App\Http\Middleware\EnsureValidTrackerWebhookSecret;
use App\Http\Middleware\EnsureWorkshopTenant;
use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        channels: __DIR__.'/../routes/channels.php',
        health: '/up',
        then: function () {
            Route::middleware('web')->group(base_path('routes/admin.php'));
            Route::middleware('web')->group(base_path('routes/agent.php'));
            Route::middleware('web')->group(base_path('routes/company.php'));
            Route::group([], base_path('routes/webhooks.php'));
            Route::prefix('api/auto-x')->middleware('api')->group(base_path('routes/auto-x.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->trustProxies(at: '*');
        $middleware->encryptCookies(except: ['appearance', 'sidebar_state']);

        $middleware->web(append: [
            HandleAppearance::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);

        $middleware->alias([
            'admin' => EnsureUserIsAdmin::class,
            'agent' => EnsureUserIsAgent::class,
            'company' => EnsureCompanyTenant::class,
            'permission' => EnsureCompanyPermission::class,
            'company-workshop' => EnsureWorkshopTenant::class,
            'tracker-webhook-secret' => EnsureValidTrackerWebhookSecret::class,
            'company.permission' => EnsureCompanyPermission::class,
        ]);
    })
    ->withSchedule(function (Schedule $schedule): void {
        $schedule->command(SyncVehicleTrips::class)
            ->everyFifteenMinutes()
            ->withoutOverlapping()
            ->runInBackground();

        $schedule->command(SyncVehicleEvents::class)
            ->everyFifteenMinutes()
            ->withoutOverlapping()
            ->runInBackground();

        $schedule->command(SyncVehicleRoutes::class)
            ->everyFiveMinutes()
            ->withoutOverlapping()
            ->runInBackground();

        $schedule->command(
            CalculateTripScores::class
        )->everyFifteenMinutes();

        $schedule->command(
            AggregateDriverScores::class
        )->hourly();

        $schedule->command(BackfillTripAddresses::class, ['--days' => 7])
            ->hourly()
            ->withoutOverlapping()
            ->runInBackground();

        $schedule->command(CheckMaintenanceSchedules::class)
            ->everyFifteenMinutes();

        $schedule->command(CheckDocumentExpiries::class)
            ->dailyAt('08:00')
            ->withoutOverlapping()
            ->runInBackground();

        // $schedule->command(SendTrackerCommand::class)
        //     ->hourly()
        //     ->withoutOverlapping()
        //     ->runInBackground();
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
