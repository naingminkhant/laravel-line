<?php

declare(strict_types=1);

use Arga\LaravelLine\Contracts\MessagingManager;
use Arga\LaravelLine\Data\SendResult;
use Arga\LaravelLine\Facades\LineMessaging;
use Arga\LaravelLine\MessagingService;

it('resolves the bound messaging manager', function () {
    expect(LineMessaging::getFacadeRoot())
        ->toBeInstanceOf(MessagingService::class)
        ->toBe(app(MessagingManager::class));
});

it('is registered as the LineMessaging alias', function () {
    expect(\LineMessaging::getFacadeRoot())->toBe(app(MessagingManager::class));
});

it('can be mocked with shouldReceive in application tests', function () {
    LineMessaging::shouldReceive('push')
        ->once()
        ->with('U123', [['type' => 'text', 'text' => 'Hi']])
        ->andReturn(new SendResult(requestId: 'req-1'));

    expect(LineMessaging::push('U123', [['type' => 'text', 'text' => 'Hi']]))
        ->requestId->toBe('req-1');
});
