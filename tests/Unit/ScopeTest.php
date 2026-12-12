<?php

declare(strict_types=1);

use Arga\LaravelLine\Enums\Scope;

it('has the LINE scope values', function () {
    expect(Scope::Profile->value)->toBe('profile')
        ->and(Scope::OpenId->value)->toBe('openid')
        ->and(Scope::Email->value)->toBe('email')
        ->and(Scope::cases())->toHaveCount(3);
});

it('normalizes enum cases and strings into a list', function () {
    expect(Scope::normalize([Scope::Profile, 'openid', Scope::Email]))
        ->toBe(['profile', 'openid', 'email']);
});

it('trims strings and drops empty strings and non-strings', function () {
    expect(Scope::normalize(['  profile ', '', '   ', 5, null, ['x'], 'email']))
        ->toBe(['profile', 'email']);
});

it('removes duplicates and keeps the first position', function () {
    expect(Scope::normalize(['openid', Scope::Profile, 'openid', 'profile', ' openid ']))
        ->toBe(['openid', 'profile']);
});

it('returns a list with sequential keys', function () {
    $result = Scope::normalize(['a' => '', 'b' => 'profile', 'c' => 'email']);

    expect($result)->toBe(['profile', 'email'])
        ->and(array_is_list($result))->toBeTrue();
});

it('accepts any iterable', function () {
    expect(Scope::normalize((fn () => yield from ['profile', Scope::OpenId])()))
        ->toBe(['profile', 'openid']);
});

it('returns an empty list for no scopes', function () {
    expect(Scope::normalize([]))->toBe([]);
});
