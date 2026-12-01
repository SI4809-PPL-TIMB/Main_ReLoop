<?php

namespace App\Providers;

use App\Support\CustomMigrator;
use App\Models\MitraPengepul;
use App\Models\Listing;
use App\Models\Order;
use App\Services\StreakService;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\MessageBag;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\ViewErrorBag;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->extend('migrator', function ($migrator, $app) {
            return new CustomMigrator(
                $app['migration.repository'],
                $app['db'],
                $app['files'],
                $app['events']
            );
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Listing::created(function (Listing $listing) {
            if ($listing->status === Listing::AKTIF && $listing->published_at) {
                app(StreakService::class)->record($listing->user_id, StreakService::LISTING);
            }
        });
        Listing::updated(function (Listing $listing) {
            if ($listing->wasChanged('published_at') && $listing->published_at && $listing->status === Listing::AKTIF) {
                app(StreakService::class)->record($listing->user_id, StreakService::LISTING);
            }
        });
        Order::updated(function (Order $order) {
            if ($order->wasChanged('status') && $order->status === Order::STATUS_SELESAI) {
                $users = array_unique([$order->buyer_id, $order->seller_id]);
                sort($users);
                foreach ($users as $userId) {
                    app(StreakService::class)->record($userId, StreakService::ORDER);
                }
            }
        });
        Route::model('mitra', MitraPengepul::class);

        RateLimiter::for('login', fn (Request $request) => Limit::perMinute(5)
            ->by('login:'.hash('sha256', $request->ip()))
            ->response(function (Request $request, array $headers) {
                $message = 'Terlalu banyak percobaan masuk. Coba lagi dalam '.$headers['Retry-After'].' detik.';

                if ($request->expectsJson()) {
                    return response()->json(['message' => $message], 429, $headers);
                }

                return response()->view('auth.login', [
                    'errors' => (new ViewErrorBag)->put('default', new MessageBag(['identifier' => $message])),
                ], 429, $headers);
            }));
    }
}
