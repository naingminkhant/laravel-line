<?php

declare(strict_types=1);

use Arga\LaravelLine\Data\TokenInfo;

function tokenInfoPayload(): array
{
    return ['scope' => 'profile', 'client_id' => '1440057261', 'expires_in' => 2591659];
}

it('builds from the verify response', function () {
    $info = TokenInfo::fromArray(tokenInfoPayload());

    expect($info->clientId)->toBe('1440057261')
        ->and($info->expiresIn)->toBe(2591659)
        ->and($info->scopes)->toBe(['profile']);
});

it('splits several scopes', function () {
    expect(TokenInfo::fromArray([...tokenInfoPayload(), 'scope' => 'profile openid email'])->scopes)
        ->toBe(['profile', 'openid', 'email']);
});

it('gives no scopes when scope is missing', function () {
    $data = tokenInfoPayload();
    unset($data['scope']);

    expect(TokenInfo::fromArray($data)->scopes)->toBe([]);
});

it('gives back LINE keys', function () {
    expect(TokenInfo::fromArray(tokenInfoPayload())->toArray())->toBe([
        'client_id' => '1440057261',
        'expires_in' => 2591659,
        'scope' => 'profile',
    ]);
});

it('throws when a required key is missing', function (string $key) {
    $data = tokenInfoPayload();
    unset($data[$key]);

    TokenInfo::fromArray($data);
})->with(['client_id', 'expires_in'])->throws(InvalidArgumentException::class);

it('throws when a value has the wrong type', function (string $key, mixed $value) {
    TokenInfo::fromArray([...tokenInfoPayload(), $key => $value]);
})->with([
    ['client_id', 1440057261],
    ['expires_in', 'soon'],
    ['scope', ['profile']],
])->throws(InvalidArgumentException::class);
