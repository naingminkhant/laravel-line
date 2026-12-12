<?php

declare(strict_types=1);

use Arga\LaravelLine\Contracts\LineManager;
use Arga\LaravelLine\Data\AccessToken;
use Arga\LaravelLine\Data\IdToken;
use Arga\LaravelLine\Data\Profile;
use Arga\LaravelLine\Data\TokenInfo;
use Arga\LaravelLine\Exceptions\InvalidConfigurationException;
use Arga\LaravelLine\Facades\LaravelLine;
use Arga\LaravelLine\Tests\TestCase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

function withoutSecret(): void
{
    config()->set('laravel-line.client_secret', null);
    app()->forgetInstance(LineManager::class);
    LaravelLine::clearResolvedInstance(LineManager::class);
}

function queryParams(Request $request): array
{
    parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);

    return $query;
}

function assertForm(string $url, array $body): void
{
    Http::assertSent(fn (Request $request) => $request->method() === 'POST'
        && $request->url() === $url
        && $request->hasHeader('Accept', 'application/json')
        && $request->hasHeader('Content-Type', 'application/x-www-form-urlencoded')
        && $request->data() === $body);
}

const TOKEN_URL = 'https://api.line.me/oauth2/v2.1/token';
const VERIFY_URL = 'https://api.line.me/oauth2/v2.1/verify';
const REVOKE_URL = 'https://api.line.me/oauth2/v2.1/revoke';
const PROFILE_URL = 'https://api.line.me/v2/profile';

function tokenResponse(): array
{
    return [
        'access_token' => 'bNl4YEFPI/hjFWhTqexp4MuEw5YPs',
        'expires_in' => 2592000,
        'id_token' => 'eyJhbGciOiJIUzI1NiJ9',
        'refresh_token' => 'Aa1FdeggRhTnPNNpxr8p',
        'scope' => 'profile openid',
        'token_type' => 'Bearer',
    ];
}

function refreshResponse(): array
{
    return [
        'token_type' => 'Bearer',
        'scope' => 'profile',
        'access_token' => 'bNl4YEFPI/hjFWhTqexp4MuEw',
        'expires_in' => 2591977,
        'refresh_token' => '8iFFRdyxNVNLWYeteMMJ',
    ];
}

function idTokenResponse(): array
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

function profileResponse(): array
{
    return [
        'userId' => 'U4af4980629',
        'displayName' => 'Brown',
        'pictureUrl' => 'https://profile.line-scdn.net/abcdefghijklmn',
        'statusMessage' => 'Hello, LINE!',
    ];
}

describe('token', function () {
    it('exchanges the code through the facade', function () {
        Http::fake(['api.line.me/oauth2/v2.1/token' => Http::response(tokenResponse())]);

        $token = LaravelLine::token('auth-code');

        expect($token)->toBeInstanceOf(AccessToken::class)
            ->and($token->accessToken)->toBe('bNl4YEFPI/hjFWhTqexp4MuEw5YPs')
            ->and($token->refreshToken)->toBe('Aa1FdeggRhTnPNNpxr8p')
            ->and($token->expiresIn)->toBe(2592000)
            ->and($token->scopes)->toBe(['profile', 'openid'])
            ->and($token->idToken)->toBe('eyJhbGciOiJIUzI1NiJ9');

        assertForm(TOKEN_URL, [
            'grant_type' => 'authorization_code',
            'code' => 'auth-code',
            'redirect_uri' => TestCase::REDIRECT_URI,
            'client_id' => TestCase::CLIENT_ID,
            'client_secret' => TestCase::CLIENT_SECRET,
        ]);
    });

    it('works through the injected manager', function () {
        Http::fake(['api.line.me/oauth2/v2.1/token' => Http::response(tokenResponse())]);

        expect(app(LineManager::class)->token('auth-code')->accessToken)->toBe('bNl4YEFPI/hjFWhTqexp4MuEw5YPs');
        Http::assertSentCount(1);
    });

    it('needs a client secret and sends nothing without it', function () {
        Http::fake();
        withoutSecret();

        expect(fn () => LaravelLine::token('auth-code'))
            ->toThrow(InvalidConfigurationException::class, 'LINE_CLIENT_SECRET');
        Http::assertNothingSent();
    });
});

describe('refreshToken', function () {
    it('refreshes through the facade', function () {
        Http::fake(['api.line.me/oauth2/v2.1/token' => Http::response(refreshResponse())]);

        $token = LaravelLine::refreshToken('old-refresh');

        expect($token->accessToken)->toBe('bNl4YEFPI/hjFWhTqexp4MuEw')
            ->and($token->refreshToken)->toBe('8iFFRdyxNVNLWYeteMMJ')
            ->and($token->scopes)->toBe(['profile'])
            ->and($token->idToken)->toBeNull();

        assertForm(TOKEN_URL, [
            'grant_type' => 'refresh_token',
            'refresh_token' => 'old-refresh',
            'client_id' => TestCase::CLIENT_ID,
            'client_secret' => TestCase::CLIENT_SECRET,
        ]);
    });

    it('works through the injected manager', function () {
        Http::fake(['api.line.me/oauth2/v2.1/token' => Http::response(refreshResponse())]);

        expect(app(LineManager::class)->refreshToken('old-refresh'))->toBeInstanceOf(AccessToken::class);
    });

    it('omits client_secret when none is configured', function () {
        Http::fake(['api.line.me/oauth2/v2.1/token' => Http::response(refreshResponse())]);
        withoutSecret();

        LaravelLine::refreshToken('old-refresh');

        assertForm(TOKEN_URL, [
            'grant_type' => 'refresh_token',
            'refresh_token' => 'old-refresh',
            'client_id' => TestCase::CLIENT_ID,
        ]);
    });
});

describe('verifyToken', function () {
    it('verifies through the facade', function () {
        Http::fake(['api.line.me/oauth2/v2.1/verify*' => Http::response([
            'scope' => 'profile', 'client_id' => '1440057261', 'expires_in' => 2591659,
        ])]);

        $info = LaravelLine::verifyToken('the-access-token');

        expect($info)->toBeInstanceOf(TokenInfo::class)
            ->and($info->clientId)->toBe('1440057261')
            ->and($info->expiresIn)->toBe(2591659)
            ->and($info->scopes)->toBe(['profile']);

        Http::assertSent(fn (Request $request) => $request->method() === 'GET'
            && str_starts_with($request->url(), VERIFY_URL.'?')
            && $request->hasHeader('Accept', 'application/json')
            && queryParams($request) === ['access_token' => 'the-access-token']);
    });

    it('works through the injected manager', function () {
        Http::fake(['api.line.me/oauth2/v2.1/verify*' => Http::response([
            'scope' => 'profile', 'client_id' => '1440057261', 'expires_in' => 10,
        ])]);

        expect(app(LineManager::class)->verifyToken('t')->expiresIn)->toBe(10);
    });
});

describe('revokeToken', function () {
    it('revokes through the facade and accepts an empty body', function () {
        Http::fake(['api.line.me/oauth2/v2.1/revoke' => Http::response('', 200)]);

        expect(LaravelLine::revokeToken('the-access-token'))->toBeNull();

        assertForm(REVOKE_URL, [
            'access_token' => 'the-access-token',
            'client_id' => TestCase::CLIENT_ID,
            'client_secret' => TestCase::CLIENT_SECRET,
        ]);
    });

    it('works through the injected manager', function () {
        Http::fake(['api.line.me/oauth2/v2.1/revoke' => Http::response('', 200)]);

        app(LineManager::class)->revokeToken('t');

        Http::assertSentCount(1);
    });

    it('omits client_secret when none is configured', function () {
        Http::fake(['api.line.me/oauth2/v2.1/revoke' => Http::response('', 200)]);
        withoutSecret();

        LaravelLine::revokeToken('the-access-token');

        assertForm(REVOKE_URL, [
            'access_token' => 'the-access-token',
            'client_id' => TestCase::CLIENT_ID,
        ]);
    });
});

describe('verifyIdToken', function () {
    it('verifies through the facade with a nonce', function () {
        Http::fake(['api.line.me/oauth2/v2.1/verify' => Http::response(idTokenResponse())]);

        $token = LaravelLine::verifyIdToken('the-id-token', '0987654asdf');

        expect($token)->toBeInstanceOf(IdToken::class)
            ->and($token->userId)->toBe('U1234567890abcdef1234567890abcdef')
            ->and($token->audience)->toBe('1234567890')
            ->and($token->nonce)->toBe('0987654asdf')
            ->and($token->amr)->toBe(['pwd'])
            ->and($token->name)->toBe('Taro Line')
            ->and($token->email)->toBe('taro.line@example.com');

        assertForm(VERIFY_URL, [
            'id_token' => 'the-id-token',
            'client_id' => TestCase::CLIENT_ID,
            'nonce' => '0987654asdf',
        ]);
    });

    it('leaves out the nonce when null', function () {
        Http::fake(['api.line.me/oauth2/v2.1/verify' => Http::response(idTokenResponse())]);

        app(LineManager::class)->verifyIdToken('the-id-token');

        assertForm(VERIFY_URL, [
            'id_token' => 'the-id-token',
            'client_id' => TestCase::CLIENT_ID,
        ]);
    });
});

describe('profile', function () {
    it('fetches the profile through the facade', function () {
        Http::fake(['api.line.me/v2/profile' => Http::response(profileResponse())]);

        $profile = LaravelLine::profile('the-access-token');

        expect($profile)->toBeInstanceOf(Profile::class)
            ->and($profile->userId)->toBe('U4af4980629')
            ->and($profile->displayName)->toBe('Brown')
            ->and($profile->pictureUrl)->toBe('https://profile.line-scdn.net/abcdefghijklmn')
            ->and($profile->statusMessage)->toBe('Hello, LINE!');

        Http::assertSent(fn (Request $request) => $request->method() === 'GET'
            && $request->url() === PROFILE_URL
            && $request->hasHeader('Authorization', 'Bearer the-access-token')
            && $request->hasHeader('Accept', 'application/json'));
    });

    it('works through the injected manager', function () {
        Http::fake(['api.line.me/v2/profile' => Http::response(profileResponse())]);

        expect(app(LineManager::class)->profile('t')->displayName)->toBe('Brown');
    });
});

it('never sends the channel secret on GET requests', function () {
    Http::fake([
        'api.line.me/oauth2/v2.1/verify*' => Http::response(['scope' => 'profile', 'client_id' => '1', 'expires_in' => 1]),
        'api.line.me/v2/profile' => Http::response(profileResponse()),
    ]);

    LaravelLine::verifyToken('the-access-token');
    LaravelLine::profile('the-access-token');

    $recorded = Http::recorded();
    expect($recorded)->toHaveCount(2);

    foreach ($recorded as [$request]) {
        expect($request->method())->toBe('GET')
            ->and($request->url())->not->toContain(TestCase::CLIENT_SECRET)
            ->and(json_encode($request->headers()))->not->toContain(TestCase::CLIENT_SECRET)
            ->and(queryParams($request))->not->toHaveKeys(['client_secret', 'client_id']);
    }
});
