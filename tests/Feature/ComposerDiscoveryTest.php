<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Facade;
use Illuminate\Support\ServiceProvider;

beforeEach(function () {
    $this->laravel = json_decode(
        (string) file_get_contents(__DIR__.'/../../composer.json'),
        true,
        flags: JSON_THROW_ON_ERROR,
    )['extra']['laravel'];
});

it('lists existing service providers', function () {
    expect($this->laravel['providers'])->not->toBeEmpty();

    foreach ($this->laravel['providers'] as $provider) {
        expect(class_exists($provider))->toBeTrue()
            ->and(is_subclass_of($provider, ServiceProvider::class))->toBeTrue();
    }
});

it('lists existing facade aliases', function () {
    expect($this->laravel['aliases'])->toHaveKeys(['LaravelLine', 'LineMessaging']);

    foreach ($this->laravel['aliases'] as $facade) {
        expect(class_exists($facade))->toBeTrue()
            ->and(is_subclass_of($facade, Facade::class))->toBeTrue();
    }
});
