<?php

declare(strict_types=1);

namespace Arga\LaravelLine\Tests;

use Arga\LaravelLine\Facades\LaravelLine;
use Arga\LaravelLine\Facades\LineMessaging;
use Arga\LaravelLine\LaravelLineServiceProvider;
use Illuminate\Support\Facades\Http;
use Orchestra\Testbench\TestCase as Orchestra;

abstract class TestCase extends Orchestra
{
    public const string CLIENT_ID = '1234567890';

    public const string CLIENT_SECRET = 'test-channel-secret';

    public const string REDIRECT_URI = 'https://example.com/line/callback';

    public const string CHANNEL_ACCESS_TOKEN = 'test-channel-access-token';

    public const string CHANNEL_SECRET = 'test-messaging-channel-secret';

    protected function setUp(): void
    {
        parent::setUp();

        // Every test must fake LINE; a real request fails the test.
        Http::preventStrayRequests();
    }

    protected function getPackageProviders($app): array
    {
        return [LaravelLineServiceProvider::class];
    }

    protected function getPackageAliases($app): array
    {
        return [
            'LaravelLine' => LaravelLine::class,
            'LineMessaging' => LineMessaging::class,
        ];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('laravel-line.client_id', self::CLIENT_ID);
        $app['config']->set('laravel-line.client_secret', self::CLIENT_SECRET);
        $app['config']->set('laravel-line.redirect', self::REDIRECT_URI);
        $app['config']->set('laravel-line.messaging.channel_access_token', self::CHANNEL_ACCESS_TOKEN);
        $app['config']->set('laravel-line.webhook.channel_secret', self::CHANNEL_SECRET);
    }
}
