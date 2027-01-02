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
        $this->app->singleton(\App\Services\BusinessEmail\MailboxProvisioner::class, fn ($app) => (config('ra_hosting_setup.driver') === 'whm' || config('ra_business_email.provision_driver') === 'whm')
            ? $app->make(\App\Services\BusinessEmail\WhmMailboxProvisioner::class) : new \App\Services\BusinessEmail\UnconfiguredMailboxProvisioner);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        \Illuminate\Pagination\Paginator::defaultView('ra.partials.pager');
        \App\Services\Stock\RaProductHistory::listen($this->app);
        // Shut down my POS: a new shop's owner gets the backup code when they sign up, whichever way the shop was made.
        \App\Models\User::created(fn ($u) => $u->ra_role === 'owner' && $u->ra_shop_id
            ? \Illuminate\Support\Facades\DB::afterCommit(fn () => rescue(fn () => \App\Services\RaShutdown::signUp($u))) : null);
        \App\Support\TestCopy::boot();
        // The app store reviewer's sample login never sends an email to anyone.
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Mail\Events\MessageSending::class, function () {
            if (($u = \Illuminate\Support\Facades\Auth::user()) instanceof \App\Models\User && $u->email === \App\Console\Commands\RaPlayReviewer::EMAIL && \App\Services\RaReviewerLogin::is($u)) return false;
        });
        // Free-trial signup: each step has its own per-visitor budget, so checking a short name never uses up the form's.
        foreach (['submit' => [10, 60], 'check' => [60, 1], 'verify' => [30, 1], 'payment' => [20, 60], 'return' => [30, 1]] as $name => [$max, $minutes]) {
            \Illuminate\Support\Facades\RateLimiter::for('ra-trial-'.$name, fn (\Illuminate\Http\Request $r) => \Illuminate\Cache\RateLimiting\Limit::perMinutes($minutes, $max)->by('ra-trial-'.$name.'|'.$r->ip()));
        }
        // 0815: a "Keep me signed in" cookie never revives a disabled account or a support identity.
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Auth\Events\Login::class, function (\Illuminate\Auth\Events\Login $e) {
            $u = $e->user;
            if ($e->remember && (($u->ra_status ?? 'active') !== 'active' || !empty($u->ra_support_grant_id))
                && \Illuminate\Support\Facades\Auth::guard($e->guard)->viaRemember()) {
                \Illuminate\Support\Facades\Auth::guard($e->guard)->logout();
                return;
            }
            if ($u instanceof \App\Models\User) \App\Services\AgentChat\RaAgentTrial::signedIn($u);
        });
        // Q-SUP-2: signing out ends any live help session the user is sharing.
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Auth\Events\Logout::class, function ($e) {
            if ($e->user && \App\Services\RaLiveSupport::installed()) {
                try { app(\App\Services\RaLiveSupport::class)->endAllFor(null, (int) $e->user->getAuthIdentifier(), 'signed_out', (int) $e->user->getAuthIdentifier()); } catch (\Throwable $x) { report($x); }
            }
        });

        //
    }
}
