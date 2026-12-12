<?php

declare(strict_types=1);

use Arga\LaravelLine\Contracts\LineManager;
use Arga\LaravelLine\Data\Profile;
use Arga\LaravelLine\Facades\LaravelLine;
use Arga\LaravelLine\LineService;

it('resolves the bound line manager', function () {
    expect(LaravelLine::getFacadeRoot())
        ->toBeInstanceOf(LineService::class)
        ->toBe(app(LineManager::class));
});

it('is registered as the LaravelLine alias', function () {
    expect(\LaravelLine::getFacadeRoot())->toBe(app(LineManager::class));
});

it('can be mocked with shouldReceive in application tests', function () {
    LaravelLine::shouldReceive('profile')
        ->once()
        ->with('access-token')
        ->andReturn(new Profile('U123', 'Brown'));

    expect(LaravelLine::profile('access-token'))
        ->toBeInstanceOf(Profile::class)
        ->userId->toBe('U123');
});
