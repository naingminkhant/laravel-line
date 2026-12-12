<?php

declare(strict_types=1);

use Arga\LaravelLine\Data\AccessToken;

function tokenPayload(array $override = []): array
{
    return array_merge([
        'access_token' => 'bNl4YEFPI/hjFWhTqexp4MuEw5YPs',
        'expires_in' => 2592000,
        'id_token' => 'eyJhbGciOiJIUzI1NiJ9',
        'refresh_token' => 'Aa1FdeggRhTnPNNpxr8p',
        'scope' => 'profile openid',
        'token_type' => 'Bearer',
    ], $override);
}

it('builds from a full token response', function () {
    $token = AccessToken::fromArray(tokenPayload());

    expect($token->accessToken)->toBe('bNl4YEFPI/hjFWhTqexp4MuEw5YPs')
        ->and($token->tokenType)->toBe('Bearer')
        ->and($token->expiresIn)->toBe(2592000)
        ->and($token->refreshToken)->toBe('Aa1FdeggRhTnPNNpxr8p')
        ->and($token->scopes)->toBe(['profile', 'openid'])
        ->and($token->idToken)->toBe('eyJhbGciOiJIUzI1NiJ9');
});

it('builds from a refresh response without id_token', function () {
    $token = AccessToken::fromArray([
        'token_type' => 'Bearer',
        'scope' => 'profile',
        'access_token' => 'bNl4YEFPI/hjFWhTqexp4MuEw',
        'expires_in' => 2591977,
        'refresh_token' => '8iFFRdyxNVNLWYeteMMJ',
    ]);

    expect($token->idToken)->toBeNull()
        ->and($token->scopes)->toBe(['profile']);
});

it('gives back LINE keys', function () {
    expect(AccessToken::fromArray(tokenPayload())->toArray())->toBe([
        'access_token' => 'bNl4YEFPI/hjFWhTqexp4MuEw5YPs',
        'token_type' => 'Bearer',
        'expires_in' => 2592000,
        'refresh_token' => 'Aa1FdeggRhTnPNNpxr8p',
        'scope' => 'profile openid',
        'id_token' => 'eyJhbGciOiJIUzI1NiJ9',
    ]);
});

it('leaves out a null id_token', function () {
    $data = tokenPayload();
    unset($data['id_token']);

    expect(AccessToken::fromArray($data)->toArray())->not->toHaveKey('id_token');
});

it('throws when a required key is missing', function (string $key) {
    $data = tokenPayload();
    unset($data[$key]);

    AccessToken::fromArray($data);
})->with(['access_token', 'token_type', 'expires_in', 'refresh_token'])
    ->throws(InvalidArgumentException::class);

it('throws when a value has the wrong type', function (string $key, mixed $value) {
    AccessToken::fromArray(tokenPayload([$key => $value]));
})->with([
    ['access_token', 123],
    ['expires_in', 'soon'],
    ['token_type', ['Bearer']],
    ['id_token', 5],
])->throws(InvalidArgumentException::class);
