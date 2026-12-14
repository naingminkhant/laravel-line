<?php

declare(strict_types=1);

use Arga\LaravelLine\Data\StatelessAccessToken;

function statelessTokenPayload(): array
{
    return ['access_token' => 'eyJhbGciOiJIUzI1NiJ9.abc', 'expires_in' => 900, 'token_type' => 'Bearer'];
}

it('maps the token', function () {
    $token = StatelessAccessToken::fromArray(statelessTokenPayload());

    expect($token->accessToken)->toBe('eyJhbGciOiJIUzI1NiJ9.abc')
        ->and($token->expiresIn)->toBe(900)
        ->and($token->tokenType)->toBe('Bearer');
});

it('defaults the token type to Bearer', function () {
    expect((new StatelessAccessToken('abc', 900))->tokenType)->toBe('Bearer');
});

it('gives back LINE keys', function () {
    expect(StatelessAccessToken::fromArray(statelessTokenPayload())->toArray())->toBe(statelessTokenPayload());
});

it('throws when a key is missing', function (string $key) {
    $data = statelessTokenPayload();
    unset($data[$key]);

    StatelessAccessToken::fromArray($data);
})->with(['access_token', 'expires_in', 'token_type'])->throws(InvalidArgumentException::class);

it('throws when a value has the wrong type', function (string $key, mixed $value) {
    StatelessAccessToken::fromArray([...statelessTokenPayload(), $key => $value]);
})->with([
    ['access_token', 1],
    ['expires_in', '900'],
    ['token_type', null],
])->throws(InvalidArgumentException::class);
