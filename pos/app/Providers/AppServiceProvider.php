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
        // Q-SUP-2: signing out ends any live help session the user is sharing.
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Auth\Events\Logout::class, function ($e) {
            if ($e->user && \App\Services\RaLiveSupport::installed()) {
                try { app(\App\Services\RaLiveSupport::class)->endAllFor(null, (int) $e->user->getAuthIdentifier(), 'signed_out', (int) $e->user->getAuthIdentifier()); } catch (\Throwable $x) { report($x); }
            }
        });

        //
    }
}
