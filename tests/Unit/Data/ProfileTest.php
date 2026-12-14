<?php

declare(strict_types=1);

use Arga\LaravelLine\Data\Profile;

function profilePayload(): array
{
    return [
        'userId' => 'U4af4980629',
        'displayName' => 'Brown',
        'pictureUrl' => 'https://profile.line-scdn.net/abcdefghijklmn',
        'statusMessage' => 'Hello, LINE!',
    ];
}

it('builds from a full profile', function () {
    $profile = Profile::fromArray(profilePayload());

    expect($profile->userId)->toBe('U4af4980629')
        ->and($profile->displayName)->toBe('Brown')
        ->and($profile->pictureUrl)->toBe('https://profile.line-scdn.net/abcdefghijklmn')
        ->and($profile->statusMessage)->toBe('Hello, LINE!');
});

it('builds without optional fields', function () {
    $profile = Profile::fromArray(['userId' => 'U1', 'displayName' => 'Brown']);

    expect($profile->pictureUrl)->toBeNull()
        ->and($profile->statusMessage)->toBeNull();
});

it('gives back LINE keys', function () {
    expect(Profile::fromArray(profilePayload())->toArray())->toBe(profilePayload());
});

it('leaves out null optional fields', function () {
    expect(Profile::fromArray(['userId' => 'U1', 'displayName' => 'Brown'])->toArray())
        ->toBe(['userId' => 'U1', 'displayName' => 'Brown']);
});

it('throws when a required key is missing', function (string $key) {
    $data = profilePayload();
    unset($data[$key]);

    Profile::fromArray($data);
})->with(['userId', 'displayName'])->throws(InvalidArgumentException::class);

it('throws when a value has the wrong type', function (string $key, mixed $value) {
    Profile::fromArray([...profilePayload(), $key => $value]);
})->with([
    ['userId', 42],
    ['displayName', ['Brown']],
    ['pictureUrl', 1],
])->throws(InvalidArgumentException::class);

it('reads the language', function () {
    $profile = Profile::fromArray([...profilePayload(), 'language' => 'en']);

    expect($profile->language)->toBe('en');
});

it('has no language when LINE sends none', function () {
    expect(Profile::fromArray(profilePayload())->language)->toBeNull();
});

it('puts the language after the status message', function () {
    $data = [...profilePayload(), 'language' => 'en'];

    expect(Profile::fromArray($data)->toArray())->toBe($data)
        ->and(array_keys(Profile::fromArray($data)->toArray()))->toBe(['userId', 'displayName', 'pictureUrl', 'statusMessage', 'language']);
});

it('leaves out a null language', function () {
    expect(Profile::fromArray(profilePayload())->toArray())->not->toHaveKey('language');
});

it('throws when the language has the wrong type', function () {
    Profile::fromArray([...profilePayload(), 'language' => 1]);
})->throws(InvalidArgumentException::class);
