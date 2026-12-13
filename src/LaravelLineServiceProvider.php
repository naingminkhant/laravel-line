<?php

declare(strict_types=1);

namespace Arga\LaravelLine;

use Arga\LaravelLine\Contracts\LineManager;
use Arga\LaravelLine\Contracts\MessagingManager;
use Arga\LaravelLine\Enums\Scope;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Foundation\Application;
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

            return new MessagingService(
                channelAccessToken: self::string($config->get('laravel-line.messaging.channel_access_token')),
                timeout: self::timeout($config->get('laravel-line.timeout')),
            );
        });

        $this->app->alias(MessagingManager::class, MessagingService::class);
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([
                self::CONFIG_FILE => $this->app->configPath('laravel-line.php'),
            ], 'laravel-line-config');
        }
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
     * The HTTP timeout in whole seconds, at least 1. A timeout of 0 would wait forever.
     */
    private static function timeout(mixed $value): int
    {
        return is_numeric($value) ? max(1, (int) $value) : 10;
    }
}
