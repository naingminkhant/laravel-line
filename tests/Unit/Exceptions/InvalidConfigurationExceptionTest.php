<?php

declare(strict_types=1);

use Arga\LaravelLine\Exceptions\InvalidConfigurationException;
use Arga\LaravelLine\Exceptions\LineException;

it('names the key, the allowed values and the given one', function () {
    $e = InvalidConfigurationException::invalid('messaging.auth_mode', 'jwt', ['static', 'stateless']);

    expect($e)->toBeInstanceOf(LineException::class)
        ->and($e)->toBeInstanceOf(InvalidArgumentException::class)
        ->and($e->getMessage())->toBe('The LINE setting [laravel-line.messaging.auth_mode] must be one of: static, stateless; [jwt] given.');
});

it('names the key and the env variable when a setting is missing', function () {
    expect(InvalidConfigurationException::missing('messaging.channel_id', 'LINE_CHANNEL_ID')->getMessage())
        ->toBe('The LINE setting [laravel-line.messaging.channel_id] is empty. Set LINE_CHANNEL_ID in your .env file.');
});
