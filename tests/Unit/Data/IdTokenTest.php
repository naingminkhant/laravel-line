<?php

declare(strict_types=1);

use Arga\LaravelLine\Data\IdToken;

function idTokenPayload(): array
{
    return [
        'iss' => 'https://access.line.me',
        'sub' => 'U1234567890abcdef1234567890abcdef',
        'aud' => '1234567890',
        'exp' => 1504169092,
        'iat' => 1504263657,
        'nonce' => '0987654asdf',
        'amr' => ['pwd'],
        'name' => 'Taro Line',
        'picture' => 'https://sample_line.me/aBcdefg123456',
        'email' => 'taro.line@example.com',
    ];
}

it('builds from a full ID token payload', function () {
    $token = IdToken::fromArray(idTokenPayload() + ['auth_time' => 1504263000]);

    expect($token->issuer)->toBe('https://access.line.me')
        ->and($token->userId)->toBe('U1234567890abcdef1234567890abcdef')
        ->and($token->audience)->toBe('1234567890')
        ->and($token->expiresAt)->toBe(1504169092)
        ->and($token->issuedAt)->toBe(1504263657)
        ->and($token->authTime)->toBe(1504263000)
        ->and($token->nonce)->toBe('0987654asdf')
        ->and($token->amr)->toBe(['pwd'])
        ->and($token->name)->toBe('Taro Line')
        ->and($token->picture)->toBe('https://sample_line.me/aBcdefg123456')
        ->and($token->email)->toBe('taro.line@example.com');
});

it('builds with only required fields', function () {
    $token = IdToken::fromArray(['iss' => 'i', 'sub' => 's', 'aud' => 'a', 'exp' => 2, 'iat' => 1]);

    expect($token->authTime)->toBeNull()
        ->and($token->nonce)->toBeNull()
        ->and($token->amr)->toBe([])
        ->and($token->name)->toBeNull()
        ->and($token->picture)->toBeNull()
        ->and($token->email)->toBeNull();
});

it('keeps only string amr values as a list', function () {
    expect(IdToken::fromArray([...idTokenPayload(), 'amr' => [1, 'pwd', null, 'lineautologin']])->amr)
        ->toBe(['pwd', 'lineautologin']);
});

it('gives back LINE keys', function () {
    expect(IdToken::fromArray(idTokenPayload())->toArray())->toEqual(idTokenPayload());
});

it('leaves out null optional fields', function () {
    $array = IdToken::fromArray(['iss' => 'i', 'sub' => 's', 'aud' => 'a', 'exp' => 2, 'iat' => 1])->toArray();

    expect($array)->toBe(['iss' => 'i', 'sub' => 's', 'aud' => 'a', 'exp' => 2, 'iat' => 1, 'amr' => []]);
});

it('throws when a required key is missing', function (string $key) {
    $data = idTokenPayload();
    unset($data[$key]);

    IdToken::fromArray($data);
})->with(['iss', 'sub', 'aud', 'exp', 'iat'])->throws(InvalidArgumentException::class);

it('throws when a value has the wrong type', function (string $key, mixed $value) {
    IdToken::fromArray([...idTokenPayload(), $key => $value]);
})->with([
    ['iss', 5],
    ['exp', 'tomorrow'],
    ['aud', ['1234567890']],
    ['email', 7],
    ['amr', 'pwd'],
])->throws(InvalidArgumentException::class);
