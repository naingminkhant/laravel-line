<?php

declare(strict_types=1);

use Arga\LaravelLine\Contracts\MessagingManager;
use Arga\LaravelLine\Data\SendResult;
use Arga\LaravelLine\Facades\LineMessaging;
use Arga\LaravelLine\MessagingService;
use Illuminate\Support\Facades\Http;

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

it('calls the profile and rich menu methods through the facade', function () {
    Http::fake([
        'api.line.me/v2/bot/profile/U1' => Http::response(['userId' => 'U1', 'displayName' => 'Brown']),
        'api.line.me/v2/bot/richmenu' => Http::response(['richMenuId' => 'richmenu-1']),
        'api.line.me/v2/bot/user/all/richmenu' => Http::response(['message' => 'Not found'], 404),
    ]);

    expect(LineMessaging::getProfile('U1')->displayName)->toBe('Brown')
        ->and(LineMessaging::createRichMenu(['name' => 'Main']))->toBe('richmenu-1')
        ->and(LineMessaging::getDefaultRichMenuId())->toBeNull();
});

it('issues a stateless token through the facade', function () {
    Http::fake(['api.line.me/oauth2/v3/token' => Http::response(['access_token' => 'abc', 'expires_in' => 900, 'token_type' => 'Bearer'])]);

    expect(LineMessaging::issueStatelessChannelAccessToken('id', 'secret')->accessToken)->toBe('abc');
});
