<?php

namespace Abdu1hanan\Relay;

use Abdu1hanan\Relay\Console\SendScheduledMessages;
use Abdu1hanan\Relay\Http\Middleware\EnsureRelayAccess;
use Abdu1hanan\Relay\Services\ChatAccessResolver;
use Abdu1hanan\Relay\Services\ChatService;
use Abdu1hanan\Relay\Services\PresenceService;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

class RelayServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../config/relay.php', 'relay');

        $this->app->singleton(ChatAccessResolver::class, function () {
            return new ChatAccessResolver();
        });

        $this->app->singleton(PresenceService::class, function ($app) {
            return new PresenceService($app->make(ChatAccessResolver::class));
        });

        $this->app->singleton(ChatService::class, function ($app) {
            return new ChatService(
                $app->make(ChatAccessResolver::class),
                $app->make(PresenceService::class)
            );
        });
    }

    public function boot(Router $router): void
    {
        $this->loadMigrationsFrom(__DIR__ . '/../database/migrations');
        $this->loadViewsFrom(__DIR__ . '/../resources/views', 'relay');

        $router->aliasMiddleware('relay.access', EnsureRelayAccess::class);

        $this->registerRoutes();
        $this->registerBroadcastChannels();

        if ($this->app->runningInConsole()) {
            $this->commands([
                SendScheduledMessages::class,
            ]);

            $this->publishes([
                __DIR__ . '/../config/relay.php' => config_path('relay.php'),
            ], 'relay-config');

            $this->publishes([
                __DIR__ . '/../resources/views' => resource_path('views/vendor/relay'),
            ], 'relay-views');
        }
    }

    protected function registerRoutes(): void
    {
        $middleware = array_values(array_unique(array_merge(
            (array) config('relay.middleware', ['web', 'auth']),
            ['relay.access']
        )));

        Route::middleware($middleware)
            ->prefix(config('relay.route_prefix', 'relay'))
            ->name('relay.')
            ->group(__DIR__ . '/../routes/web.php');
    }

    protected function registerBroadcastChannels(): void
    {
        if (file_exists(__DIR__ . '/../routes/channels.php')) {
            require __DIR__ . '/../routes/channels.php';
        }
    }
}
