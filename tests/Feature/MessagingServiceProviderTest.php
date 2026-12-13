<?php

declare(strict_types=1);

use Arga\LaravelLine\Contracts\MessagingManager;
use Arga\LaravelLine\Facades\LineMessaging;
use Arga\LaravelLine\MessagingService;
use Arga\LaravelLine\Tests\TestCase;

function messagingReresolve(): void
{
    app()->forgetInstance(MessagingManager::class);
    LineMessaging::clearResolvedInstance(MessagingManager::class);
}

function messagingConfigured(string $property): mixed
{
    return (new ReflectionProperty(MessagingService::class, $property))->getValue(app(MessagingManager::class));
}

it('binds the manager as a singleton', function () {
    expect(app(MessagingManager::class))->toBeInstanceOf(MessagingService::class)
        ->and(app(MessagingManager::class))->toBe(app(MessagingManager::class));
});

it('aliases the service class to the manager', function () {
    expect(app(MessagingService::class))->toBe(app(MessagingManager::class));
});

it('merges the messaging config', function () {
    expect(config('laravel-line.messaging'))->toBeArray()->toHaveKey('channel_access_token');
});

it('reads the channel access token from config', function () {
    expect(messagingConfigured('channelAccessToken'))->toBe(TestCase::CHANNEL_ACCESS_TOKEN);
});

it('has no channel access token by default', function () {
    $default = require __DIR__.'/../../config/laravel-line.php';

    expect($default['messaging'])->toHaveKey('channel_access_token')
        ->and($default['messaging']['channel_access_token'])->toBeNull();
});

it('treats an empty or blank token as missing', function (mixed $configured) {
    config()->set('laravel-line.messaging.channel_access_token', $configured);
    messagingReresolve();

    expect(messagingConfigured('channelAccessToken'))->toBeNull();
})->with(['empty' => '', 'blank' => '   ', 'null' => null, 'array' => [['x']]]);

it('uses the shared timeout', function (mixed $configured, int $expected) {
    config()->set('laravel-line.timeout', $configured);
    messagingReresolve();

    expect(messagingConfigured('timeout'))->toBe($expected);
})->with([
    'a number' => [30, 30],
    'a numeric string' => ['15', 15],
    'zero becomes one' => [0, 1],
    'not numeric' => ['soon', 10],
]);
