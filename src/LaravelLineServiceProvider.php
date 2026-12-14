<?php

declare(strict_types=1);

namespace Arga\LaravelLine;

use Arga\LaravelLine\Contracts\LineManager;
use Arga\LaravelLine\Contracts\MessagingManager;
use Arga\LaravelLine\Enums\AuthMode;
use Arga\LaravelLine\Enums\Scope;
use Arga\LaravelLine\Exceptions\InvalidConfigurationException;
use Arga\LaravelLine\Http\Controllers\LineWebhookController;
use Arga\LaravelLine\Http\Middleware\VerifyLineWebhookSignature;
use Arga\LaravelLine\Notifications\LineChannel;
use Arga\LaravelLine\Webhook\SignatureValidator;
use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Container\Container;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Notifications\ChannelManager;
use Illuminate\Routing\Route;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Route as RouteFacade;
use Illuminate\Support\ServiceProvider;

class LaravelLineServiceProvider extends ServiceProvider
{
    private const string CONFIG_FILE = __DIR__.'/../config/laravel-line.php';

    public function register(): void
    {
        $this->mergeConfigFrom(self::CONFIG_FILE, 'laravel-line');

        $this->app->singleton(LineManager::class, static function (Application $app): LineService {
            $config = $app->make(Repository::class);

            return new LineService(
                clientId: self::string($config->get('laravel-line.client_id')),
                clientSecret: self::string($config->get('laravel-line.client_secret')),
                redirectUri: self::string($config->get('laravel-line.redirect')),
                scopes: self::scopes($config->get('laravel-line.scopes')),
                timeout: self::timeout($config->get('laravel-line.timeout')),
            );
        });

        $this->app->alias(LineManager::class, LineService::class);

        $this->app->singleton(MessagingManager::class, static function (Application $app): MessagingService {
            $config = $app->make(Repository::class);
            $authMode = self::authMode($config->get('laravel-line.messaging.auth_mode'));

            return new MessagingService(
                channelAccessToken: self::string($config->get('laravel-line.messaging.channel_access_token')),
                timeout: self::timeout($config->get('laravel-line.timeout')),
                channelId: self::string($config->get('laravel-line.messaging.channel_id')),
                // A config file published before 2.4 has no messaging.channel_secret. The webhook
                // secret is the same Messaging API channel secret.
                channelSecret: self::string($config->get('laravel-line.messaging.channel_secret'))
                    ?? self::string($config->get('laravel-line.webhook.channel_secret')),
                authMode: $authMode,
                cache: $authMode === AuthMode::Stateless ? $app->make(CacheRepository::class) : null,
            );
        });

        $this->app->alias(MessagingManager::class, MessagingService::class);

        $this->app->singleton(SignatureValidator::class, static function (Application $app): SignatureValidator {
            return new SignatureValidator(
                channelSecret: self::string($app->make(Repository::class)->get('laravel-line.webhook.channel_secret')),
            );
        });

        // The "line" notification channel. via() can also return LineChannel::class, which works without this.
        $this->callAfterResolving(ChannelManager::class, static function (ChannelManager $channels): void {
            // Not a static closure: the manager binds it to itself.
            $channels->extend('line', fn (Container $app): LineChannel => $app->make(LineChannel::class));
        });
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([
                self::CONFIG_FILE => $this->app->configPath('laravel-line.php'),
            ], 'laravel-line-config');
        }

        $this->app->make(Router::class)->aliasMiddleware('line.signature', VerifyLineWebhookSignature::class);

        // Route::lineWebhook('line/webhook') registers the webhook route. The controller checks the signature itself.
        // Not a static closure: the router binds macros to itself.
        Router::macro('lineWebhook', function (string $uri = 'line/webhook'): Route {
            return RouteFacade::post($uri, LineWebhookController::class);
        });
    }

    /**
     * A config value as a non-empty string, or null.
     */
    private static function string(mixed $value): ?string
    {
        if (is_int($value)) {
            $value = (string) $value;
        }

        return is_string($value) && trim($value) !== '' ? $value : null;
    }

    /**
     * The configured scopes as a list (an array, or a string split on spaces or commas).
     *
     * @return list<string>
     */
    private static function scopes(mixed $value): array
    {
        if (is_string($value)) {
            $value = preg_split('/[\s,]+/', $value, -1, PREG_SPLIT_NO_EMPTY);
        }

        $scopes = is_iterable($value) ? Scope::normalize($value) : [];

        return $scopes !== [] ? $scopes : [Scope::Profile->value, Scope::OpenId->value, Scope::Email->value];
    }

    /**
     * The Messaging API auth mode. Empty (or missing, in a config file published before 2.4) means static.
     */
    private static function authMode(mixed $value): AuthMode
    {
        if ($value instanceof AuthMode) {
            return $value;
        }

        if ($value === null || (is_string($value) && trim($value) === '')) {
            return AuthMode::Static;
        }

        $mode = is_string($value) ? strtolower(trim($value)) : get_debug_type($value);

        return AuthMode::tryFrom($mode) ?? throw InvalidConfigurationException::invalid(
            'messaging.auth_mode',
            $mode,
            array_map(static fn (AuthMode $case): string => $case->value, AuthMode::cases()),
        );
    }

    /**
     * The HTTP timeout in whole seconds, at least 1. A timeout of 0 would wait forever.
     */
    private static function timeout(mixed $value): int
    {
        return is_numeric($value) ? max(1, (int) $value) : 10;
    }
}
