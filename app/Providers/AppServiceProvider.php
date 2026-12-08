<?php

namespace App\Providers;

use App\Models\User;
use App\Support\SubjectImport\BackgroundReading;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Queue;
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
        // Laravel's default page links need Tailwind, which this app does not use.
        Paginator::defaultView('pagination.roomlink');

        // Campuses, buildings, floors, rooms, equipment, colleges, semesters and
        // administrator accounts are managed by the Super Administrator only.
        Gate::define('administer-system', fn (User $user): bool => $user->isSuperAdmin());

        // The queue worker says it is running, so imports know they can read
        // photos and scans in the background (see BackgroundReading).
        Queue::looping(fn () => Cache::put(BackgroundReading::WORKER_KEY, now()->getTimestamp(), 60));
    }
}
