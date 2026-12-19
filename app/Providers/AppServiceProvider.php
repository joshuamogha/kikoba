<?php

namespace App\Providers;

use App\Models\SettingManagement\SiteSetting;
use App\Models\UserManagement\Group;
use App\Models\UserManagement\User;
use App\Policies\UserManagement\GroupPolicy;
use App\Support\Push\LogPushGateway;
use App\Support\Push\PushGateway;
use App\Support\Sms\KapuSmsGateway;
use App\Support\Sms\LogSmsGateway;
use App\Support\Sms\SmsGateway;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Without an API key nothing is sent; messages are only written to the log.
        $this->app->bind(SmsGateway::class, fn (): SmsGateway => filled(config('services.kapu_sms.api_key'))
            ? new KapuSmsGateway(config('services.kapu_sms'))
            : new LogSmsGateway);

        // Until a Firebase project is connected, pushes are only written to the log.
        $this->app->bind(PushGateway::class, fn (): PushGateway => new LogPushGateway);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Paginator::useBootstrapFive();

        View::composer(['backend.*', 'auth.*', 'partials.*', 'landing', 'welcome', 'privacy-policy', 'delete-account'], fn ($view) => $view->with('site', SiteSetting::current()));

        Gate::policy(Group::class, GroupPolicy::class);

        Gate::define('platform-admin', fn (User $user): bool => (bool) $user->is_platform_admin);
    }
}
