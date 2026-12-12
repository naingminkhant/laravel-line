<?php

declare(strict_types=1);

use Arga\LaravelLine\Enums\Scope;
use Arga\LaravelLine\Exceptions\InvalidConfigurationException;
use Arga\LaravelLine\LineService;

function lineService(array $overrides = []): LineService
{
    return new LineService(...[
        'clientId' => '1234567890',
        'clientSecret' => 'secret',
        'redirectUri' => 'https://example.com/line/callback',
        ...$overrides,
    ]);
}

function queryOf(string $url): array
{
    parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

    return $query;
}

it('starts with the LINE authorize endpoint', function () {
    expect(lineService()->authorizationUrl('abc'))
        ->toStartWith('https://access.line.me/oauth2/v2.1/authorize?');
});

it('carries the required parameters', function () {
    expect(queryOf(lineService()->authorizationUrl('state-1')))->toBe([
        'response_type' => 'code',
        'client_id' => '1234567890',
        'redirect_uri' => 'https://example.com/line/callback',
        'state' => 'state-1',
        'scope' => 'profile openid email',
    ]);
});

it('encodes the scope separator as %20', function () {
    $url = lineService()->authorizationUrl('abc');

    expect($url)->toContain('scope=profile%20openid%20email')
        ->and($url)->not->toContain('+');
});

it('accepts enum and string scopes', function () {
    $query = queryOf(lineService()->authorizationUrl('abc', [Scope::Profile, 'openid', 'profile']));

    expect($query['scope'])->toBe('profile openid');
});

it('falls back to the configured scopes for an empty array', function () {
    $query = queryOf(lineService(['scopes' => ['profile']])->authorizationUrl('abc', []));

    expect($query['scope'])->toBe('profile');
});

it('falls back to the configured scopes when all given scopes are blank', function () {
    expect(queryOf(lineService(['scopes' => ['email']])->authorizationUrl('abc', ['', ' ']))['scope'])
        ->toBe('email');
});

it('adds the nonce only when given', function (?string $nonce, bool $present) {
    $query = queryOf(lineService()->authorizationUrl('abc', nonce: $nonce));

    expect(array_key_exists('nonce', $query))->toBe($present);
    if ($present) {
        expect($query['nonce'])->toBe($nonce);
    }
})->with([
    'given' => ['n-0S6_WzA2Mj', true],
    'null' => [null, false],
    'empty' => ['', false],
]);

it('adds extra parameters and converts booleans', function () {
    $query = queryOf(lineService()->authorizationUrl('abc', parameters: [
        'prompt' => 'consent',
        'bot_prompt' => 'aggressive',
        'initial_amr_display' => true,
        'disable_auto_login' => false,
        'max_age' => 3600,
    ]));

    expect($query)->toMatchArray([
        'prompt' => 'consent',
        'bot_prompt' => 'aggressive',
        'initial_amr_display' => 'true',
        'disable_auto_login' => 'false',
        'max_age' => '3600',
    ]);
});

it('does not let extra parameters override reserved keys', function () {
    $query = queryOf(lineService()->authorizationUrl('real-state', [Scope::Profile], 'real-nonce', [
        'response_type' => 'token',
        'client_id' => 'evil',
        'redirect_uri' => 'https://evil.test',
        'state' => 'evil-state',
        'scope' => 'email',
        'nonce' => 'evil-nonce',
    ]));

    expect($query)->toBe([
        'response_type' => 'code',
        'client_id' => '1234567890',
        'redirect_uri' => 'https://example.com/line/callback',
        'state' => 'real-state',
        'scope' => 'profile',
        'nonce' => 'real-nonce',
    ]);
});

it('takes a nonce from the extra parameters when no nonce argument is given', function () {
    $query = queryOf(lineService()->authorizationUrl('abc', parameters: ['nonce' => 'from-parameters']));

    expect($query['nonce'])->toBe('from-parameters');
});

it('rejects an empty state', function (string $state) {
    lineService()->authorizationUrl($state);
})->with(['', ' ', "\t\n"])->throws(InvalidArgumentException::class);

it('requires a client id', function () {
    lineService(['clientId' => null])->authorizationUrl('abc');
})->throws(InvalidConfigurationException::class, 'LINE_CLIENT_ID');

it('requires a redirect uri', function () {
    lineService(['redirectUri' => null])->authorizationUrl('abc');
})->throws(InvalidConfigurationException::class, 'LINE_REDIRECT_URI');
