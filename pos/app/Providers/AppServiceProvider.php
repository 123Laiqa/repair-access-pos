<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Business Email: one connector per request so an SMTP connection can be reused within a run.
        $this->app->singleton(\App\Services\BusinessEmail\MailConnector::class, \App\Services\BusinessEmail\ImapSmtpConnector::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Free-trial signup: each step has its own per-visitor budget, so checking a short name never uses up the form's.
        foreach (['submit' => [10, 60], 'check' => [60, 1], 'verify' => [30, 1], 'payment' => [20, 60], 'return' => [30, 1]] as $name => [$max, $minutes]) {
            \Illuminate\Support\Facades\RateLimiter::for('ra-trial-'.$name, fn (\Illuminate\Http\Request $r) => \Illuminate\Cache\RateLimiting\Limit::perMinutes($minutes, $max)->by('ra-trial-'.$name.'|'.$r->ip()));
        }
        // Q-SUP-2: signing out ends any live help session the user is sharing.
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Auth\Events\Logout::class, function ($e) {
            if ($e->user && \App\Services\RaLiveSupport::installed()) {
                try { app(\App\Services\RaLiveSupport::class)->endAllFor(null, (int) $e->user->getAuthIdentifier(), 'signed_out', (int) $e->user->getAuthIdentifier()); } catch (\Throwable $x) { report($x); }
            }
        });

        //
    }
}
