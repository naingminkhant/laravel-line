<?php

declare(strict_types=1);

use Arga\LaravelLine\Contracts\LineManager;
use Arga\LaravelLine\Exceptions\InvalidConfigurationException;
use Arga\LaravelLine\Facades\LaravelLine;
use Arga\LaravelLine\LaravelLineServiceProvider;
use Arga\LaravelLine\LineService;

function reresolve(): void
{
    app()->forgetInstance(LineManager::class);
    LaravelLine::clearResolvedInstance(LineManager::class);
}

function configuredValue(string $property): mixed
{
    return (new ReflectionProperty(LineService::class, $property))->getValue(app(LineManager::class));
}

afterEach(function () {
    if (file_exists(config_path('laravel-line.php'))) {
        unlink(config_path('laravel-line.php'));
    }
});

it('binds the manager as a singleton', function () {
    expect(app(LineManager::class))->toBeInstanceOf(LineService::class)
        ->and(app(LineManager::class))->toBe(app(LineManager::class));
});

it('aliases the service class to the manager', function () {
    expect(app(LineService::class))->toBe(app(LineManager::class));
});

it('merges the default config', function () {
    expect(config('laravel-line.scopes'))->toBe(['profile', 'openid', 'email'])
        ->and(config('laravel-line.timeout'))->toBeInt()->toBeGreaterThan(0);
});

it('reads scopes from a string', function (string $configured) {
    config()->set('laravel-line.scopes', $configured);
    reresolve();

    expect(configuredValue('scopes'))->toBe(['profile', 'email']);
})->with(['space separated' => 'profile email', 'comma separated' => 'profile,email', 'mixed' => ' profile, email ']);

it('falls back to the default scopes when none are configured', function () {
    config()->set('laravel-line.scopes', []);
    reresolve();

    expect(configuredValue('scopes'))->toBe(['profile', 'openid', 'email']);
});

it('normalizes the timeout', function (mixed $configured, int $expected) {
    config()->set('laravel-line.timeout', $configured);
    reresolve();

    expect(configuredValue('timeout'))->toBe($expected);
})->with([
    'zero string' => ['0', 1],
    'negative' => [-5, 1],
    'non numeric' => ['abc', 10],
    'null' => [null, 10],
    'numeric string' => ['30', 30],
    'int' => [15, 15],
]);

it('treats an empty client id as missing', function (mixed $value) {
    config()->set('laravel-line.client_id', $value);
    reresolve();

    app(LineManager::class)->authorizationUrl('state');
})->with(['', '   ', null])->throws(InvalidConfigurationException::class, 'LINE_CLIENT_ID');

it('publishes the config by tag', function () {
    $this->artisan('vendor:publish', ['--tag' => 'laravel-line-config'])->assertSuccessful();

    expect(config_path('laravel-line.php'))->toBeFile()
        ->and(file_get_contents(config_path('laravel-line.php')))
        ->toBe(file_get_contents(__DIR__.'/../../config/laravel-line.php'));
});

it('publishes the config by provider', function () {
    $this->artisan('vendor:publish', ['--provider' => LaravelLineServiceProvider::class])->assertSuccessful();

    expect(file_get_contents(config_path('laravel-line.php')))
        ->toBe(file_get_contents(__DIR__.'/../../config/laravel-line.php'));
});
