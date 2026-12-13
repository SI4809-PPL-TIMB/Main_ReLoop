<?php

namespace App\Providers;

use App\Support\CustomMigrator;
use App\Models\MitraPengepul;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\View;
use Illuminate\Support\MessageBag;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\ViewErrorBag;
use Illuminate\Support\Facades\URL;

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
        \App\Models\Listing::created(function (\App\Models\Listing $listing) {
            if ($listing->status === \App\Models\Listing::AKTIF && $listing->published_at) {
                app(\App\Services\DailyStreak::class)->record($listing->user, 'listing_published', $listing->id);
            }
        });
        \App\Models\Listing::updated(function (\App\Models\Listing $listing) {
            if ($listing->wasChanged('published_at') && $listing->published_at && $listing->status === \App\Models\Listing::AKTIF) {
                app(\App\Services\DailyStreak::class)->record($listing->user, 'listing_published', $listing->id);
            }
        });
        \App\Models\Order::updated(function (\App\Models\Order $order) {
            if ($order->wasChanged('status') && $order->status === \App\Models\Order::STATUS_SELESAI) {
                $ids = array_unique([$order->buyer_id, $order->seller_id]);
                sort($ids);
                foreach ($ids as $id) {
                    $user = \App\Models\User::find($id);
                    if ($user) app(\App\Services\DailyStreak::class)->record($user, 'order_completed', $order->id);
                }
            }
        });
        // 10.3 · Setoran yang selesai dihitung sebagai aktivitas penyetor (streak dan badge).
        \App\Models\OrderSetor::updated(function (\App\Models\OrderSetor $order) {
            if ($order->wasChanged('status') && $order->status === \App\Models\OrderSetor::STATUS_SELESAI) {
                app(\App\Services\DailyStreak::class)->record($order->user, 'deposit_completed', $order->id);
            }
        });
        Route::model('mitra', MitraPengepul::class);

        // 11.2 · Bagikan jumlah notifikasi belum dibaca ke komponen ikon lonceng dan halaman akun.
        View::composer(['components.notification-bell', 'account'], function ($view) {
            $user = Auth::user();
            $view->with('unreadNotificationsCount', $user ? $user->unreadNotifications()->count() : 0);
        });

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

        // 12.2.1 · Paksa skema HTTPS di production atau saat APP_URL memakai https:// (Laravel Cloud).
        if ($this->app->isProduction() || str_starts_with((string) config('app.url'), 'https://')) {
            URL::forceScheme('https');
        }
    }
}
