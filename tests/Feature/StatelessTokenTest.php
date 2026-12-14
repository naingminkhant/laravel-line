<?php

declare(strict_types=1);

use Arga\LaravelLine\Contracts\MessagingManager;
use Arga\LaravelLine\Data\StatelessAccessToken;
use Arga\LaravelLine\Enums\AuthMode;
use Arga\LaravelLine\Exceptions\InvalidConfigurationException;
use Arga\LaravelLine\Exceptions\LineApiException;
use Arga\LaravelLine\Facades\LineMessaging;
use Arga\LaravelLine\Messages\TextMessage;
use Arga\LaravelLine\MessagingService;
use Arga\LaravelLine\Tests\Fixtures\LineNotification;
use Arga\LaravelLine\Tests\Fixtures\LineUser;
use Arga\LaravelLine\Tests\TestCase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

const STATELESS_CHANNEL_ID = '1654321098';

const STATELESS_CHANNEL_SECRET = 'stateless-channel-secret';

const STATELESS_TOKEN_URL = 'https://api.line.me/oauth2/v3/token';

function statelessReresolve(): void
{
    app()->forgetInstance(MessagingManager::class);
    LineMessaging::clearResolvedInstance(MessagingManager::class);
}

function statelessConfigure(array $messaging = []): void
{
    config(['laravel-line.messaging' => [
        ...config('laravel-line.messaging'),
        'channel_id' => STATELESS_CHANNEL_ID,
        'channel_secret' => STATELESS_CHANNEL_SECRET,
        ...$messaging,
    ]]);
    statelessReresolve();
}

function statelessMode(array $messaging = []): void
{
    statelessConfigure(['auth_mode' => 'stateless', ...$messaging]);
}

/**
 * Fake the token endpoint (a new token on every call) and the Messaging API. Returns a counter of issued tokens.
 */
function statelessFake(int $expiresIn = 900, int $messagingStatus = 200): object
{
    $counter = new stdClass;
    $counter->issued = 0;

    Http::fake([
        STATELESS_TOKEN_URL => static function () use ($counter, $expiresIn) {
            $counter->issued++;

            return Http::response(['access_token' => 'token-'.$counter->issued, 'expires_in' => $expiresIn, 'token_type' => 'Bearer']);
        },
        'api.line.me/*' => Http::response($messagingStatus === 200 ? ['type' => 'none', 'totalUsage' => 1] : ['message' => 'Authentication failed'], $messagingStatus),
    ]);

    return $counter;
}

function statelessAssertBearer(string $token): void
{
    Http::assertSent(static fn (Request $request): bool => $request->url() !== STATELESS_TOKEN_URL
        && $request->header('Authorization') === ['Bearer '.$token]);
}

function statelessAssertToken(string $clientId, string $clientSecret): void
{
    Http::assertSentCount(1);
    Http::assertSent(static fn (Request $request): bool => $request->method() === 'POST'
        && $request->url() === STATELESS_TOKEN_URL
        && ! $request->hasHeader('Authorization')
        && str_starts_with($request->header('Content-Type')[0], 'application/x-www-form-urlencoded')
        && $request->body() === http_build_query([
            'grant_type' => 'client_credentials',
            'client_id' => $clientId,
            'client_secret' => $clientSecret,
        ]));
}

function statelessIssueFake(): void
{
    Http::fake([STATELESS_TOKEN_URL => Http::response(['access_token' => 'abc', 'expires_in' => 900, 'token_type' => 'Bearer'])]);
}

function statelessQuota(): void
{
    Http::fake(['api.line.me/v2/bot/message/quota' => Http::response(['type' => 'none'])]);
}

describe('issuing a token', function () {
    it('issues a token from explicit credentials', function () {
        statelessIssueFake();
        $token = LineMessaging::issueStatelessChannelAccessToken('my-id', 'my-secret');

        expect($token)->toBeInstanceOf(StatelessAccessToken::class)
            ->and($token->accessToken)->toBe('abc')
            ->and($token->expiresIn)->toBe(900)
            ->and($token->tokenType)->toBe('Bearer');
        statelessAssertToken('my-id', 'my-secret');
    });

    it('issues a token from the config', function () {
        statelessIssueFake();
        statelessConfigure();

        LineMessaging::issueStatelessChannelAccessToken();

        statelessAssertToken(STATELESS_CHANNEL_ID, STATELESS_CHANNEL_SECRET);
    });

    it('takes one explicit value and the other from the config', function () {
        statelessIssueFake();
        statelessConfigure();

        LineMessaging::issueStatelessChannelAccessToken(clientSecret: 'other-secret');

        statelessAssertToken(STATELESS_CHANNEL_ID, 'other-secret');
    });

    it('issues a new token on every call', function () {
        statelessIssueFake();
        LineMessaging::issueStatelessChannelAccessToken('my-id', 'my-secret');
        LineMessaging::issueStatelessChannelAccessToken('my-id', 'my-secret');

        Http::assertSentCount(2);
    });

    it('falls back to the webhook secret', function () {
        statelessIssueFake();
        statelessConfigure(['channel_secret' => null]);

        LineMessaging::issueStatelessChannelAccessToken();

        statelessAssertToken(STATELESS_CHANNEL_ID, TestCase::CHANNEL_SECRET);
    });

    it('prefers the messaging secret over the webhook secret', function () {
        statelessIssueFake();
        statelessConfigure();

        LineMessaging::issueStatelessChannelAccessToken();

        Http::assertSent(static fn (Request $request): bool => str_contains($request->body(), 'client_secret='.STATELESS_CHANNEL_SECRET));
    });

    it('needs the channel ID in the config', function (mixed $value) {
        statelessIssueFake();
        statelessConfigure(['channel_id' => $value]);

        expect(fn () => LineMessaging::issueStatelessChannelAccessToken())
            ->toThrow(InvalidConfigurationException::class, 'messaging.channel_id');
        Http::assertNothingSent();
    })->with(['null' => null, 'empty' => '', 'blank' => '  ']);

    it('needs the channel secret in the config', function () {
        statelessIssueFake();
        config(['laravel-line.webhook.channel_secret' => null]);
        statelessConfigure(['channel_secret' => null]);

        expect(fn () => LineMessaging::issueStatelessChannelAccessToken())
            ->toThrow(InvalidConfigurationException::class, 'messaging.channel_secret');
        Http::assertNothingSent();
    });

    it('refuses blank explicit values', function (?string $id, ?string $secret) {
        statelessIssueFake();
        statelessConfigure();

        expect(fn () => LineMessaging::issueStatelessChannelAccessToken($id, $secret))
            ->toThrow(InvalidArgumentException::class);
        Http::assertNothingSent();
    })->with([
        'empty ID' => ['', 'secret'],
        'blank ID' => ['  ', 'secret'],
        'empty secret' => ['id', ''],
        'blank secret' => ['id', ' '],
    ]);

    it('throws the error LINE gives', function () {
        Http::fake([STATELESS_TOKEN_URL => Http::response([
            'error' => 'invalid_request',
            'error_description' => "Invalid 'client_credentials'.",
        ], 400)]);

        try {
            LineMessaging::issueStatelessChannelAccessToken('id', 'wrong');
        } catch (LineApiException $e) {
            expect($e->status)->toBe(400)
                ->and($e->error)->toBe('invalid_request')
                ->and($e->errorDescription)->toBe("Invalid 'client_credentials'.");

            return;
        }

        throw new RuntimeException('No LineApiException was thrown.');
    });

    it('throws for a token body it cannot read', function () {
        Http::fake([STATELESS_TOKEN_URL => Http::response(['access_token' => 'abc'])]);

        LineMessaging::issueStatelessChannelAccessToken('id', 'secret');
    })->throws(LineApiException::class, 'unexpected response');
});

describe('the stateless auth mode', function () {
    it('issues a token for the first call and sends it as Bearer', function () {
        statelessMode();
        $counter = statelessFake();

        LineMessaging::getQuota();

        expect($counter->issued)->toBe(1);
        statelessAssertBearer('token-1');
        Http::assertSentCount(2);
    });

    it('does not send the static channel access token', function () {
        statelessMode();
        statelessFake();

        LineMessaging::getQuota();

        Http::assertNotSent(static fn (Request $request): bool => $request->header('Authorization') === ['Bearer '.TestCase::CHANNEL_ACCESS_TOKEN]);
    });

    it('works without a static channel access token', function () {
        statelessMode(['channel_access_token' => null]);
        statelessFake();

        LineMessaging::getQuota();

        statelessAssertBearer('token-1');
    });

    it('reuses the token', function () {
        statelessMode();
        $counter = statelessFake();

        LineMessaging::getQuota();
        LineMessaging::getQuota();
        LineMessaging::getQuotaConsumption();

        expect($counter->issued)->toBe(1);
        Http::assertSentCount(4);
    });

    it('keeps the token in the cache for expires_in minus 60 seconds', function () {
        statelessMode();
        statelessFake();

        LineMessaging::getQuota();

        expect(Cache::get('laravel-line:stateless-token:'.STATELESS_CHANNEL_ID))->toBe('token-1');
    });

    it('still has the token after 13 minutes', function () {
        statelessMode();
        $counter = statelessFake();

        LineMessaging::getQuota();
        $this->travel(13)->minutes();
        LineMessaging::getQuota();

        expect($counter->issued)->toBe(1);
        statelessAssertBearer('token-1');
    });

    it('issues a new token after 15 minutes', function () {
        statelessMode();
        $counter = statelessFake();

        LineMessaging::getQuota();
        $this->travel(15)->minutes();
        LineMessaging::getQuota();

        expect($counter->issued)->toBe(2);
        statelessAssertBearer('token-2');
    });

    it('keeps a 900-second token for exactly 840 seconds', function () {
        statelessMode();
        $counter = statelessFake();
        $this->freezeSecond();

        LineMessaging::getQuota();
        $this->travel(839)->seconds();
        LineMessaging::getQuota();

        expect($counter->issued)->toBe(1);

        $this->travel(1)->seconds();
        LineMessaging::getQuota();

        expect($counter->issued)->toBe(2);
    });

    it('does not cache a token that lives 60 seconds or less', function (int $expiresIn) {
        statelessMode();
        $counter = statelessFake($expiresIn);

        LineMessaging::getQuota();
        LineMessaging::getQuota();

        expect($counter->issued)->toBe(2)
            ->and(Cache::get('laravel-line:stateless-token:'.STATELESS_CHANNEL_ID))->toBeNull();
    })->with([60, 30, 0]);

    it('drops the token on a 401 and issues a new one next time', function () {
        statelessMode();
        $counter = statelessFake(messagingStatus: 401);

        expect(fn () => LineMessaging::getQuota())->toThrow(LineApiException::class);
        expect($counter->issued)->toBe(1)
            ->and(Cache::get('laravel-line:stateless-token:'.STATELESS_CHANNEL_ID))->toBeNull();

        expect(fn () => LineMessaging::getQuota())->toThrow(LineApiException::class);
        expect($counter->issued)->toBe(2);
        // The 401 itself is not retried: one Messaging call per attempt.
        Http::assertSentCount(4);
    });

    it('keeps the token on other errors', function () {
        statelessMode();
        $counter = statelessFake(messagingStatus: 403);

        expect(fn () => LineMessaging::getQuota())->toThrow(LineApiException::class);
        expect(fn () => LineMessaging::getQuota())->toThrow(LineApiException::class);

        expect($counter->issued)->toBe(1);
    });

    it('accepts the mode in any case with spaces', function () {
        statelessMode(['auth_mode' => '  STATELESS ']);
        statelessFake();

        LineMessaging::getQuota();

        statelessAssertBearer('token-1');
    });

    it('rejects an unknown mode when the manager is resolved', function () {
        statelessConfigure(['auth_mode' => 'jwt']);

        expect(fn () => app(MessagingManager::class))
            ->toThrow(InvalidConfigurationException::class, 'must be one of: static, stateless; [jwt] given');
    });

    it('is static by default', function (mixed $mode) {
        statelessConfigure(['auth_mode' => $mode]);
        statelessQuota();

        LineMessaging::getQuota();

        Http::assertSentCount(1);
        Http::assertSent(static fn (Request $request): bool => $request->header('Authorization') === ['Bearer '.TestCase::CHANNEL_ACCESS_TOKEN]);
    })->with(['null' => null, 'empty' => '', 'blank' => '  ', 'static' => 'static', 'STATIC' => ' STATIC ']);

    it('is static when the auth_mode key is missing', function () {
        config(['laravel-line.messaging' => Arr::except(config('laravel-line.messaging'), 'auth_mode')]);
        statelessReresolve();
        statelessQuota();

        LineMessaging::getQuota();

        Http::assertSentCount(1);
        Http::assertSent(static fn (Request $request): bool => $request->header('Authorization') === ['Bearer '.TestCase::CHANNEL_ACCESS_TOKEN]);
    });

    it('needs a cache in the stateless mode', function () {
        new MessagingService(null, 10, STATELESS_CHANNEL_ID, STATELESS_CHANNEL_SECRET, AuthMode::Stateless);
    })->throws(InvalidArgumentException::class);

    it('needs the channel ID to send a message', function () {
        statelessMode(['channel_id' => null]);
        Http::fake();

        expect(fn () => LineMessaging::getQuota())->toThrow(InvalidConfigurationException::class, 'messaging.channel_id');
        Http::assertNothingSent();
    });

    it('sends a notification', function () {
        statelessMode();
        $counter = statelessFake();

        (new LineUser('U1'))->notify(new LineNotification(TextMessage::make('Hello')));

        expect($counter->issued)->toBe(1);
        Http::assertSent(static fn (Request $request): bool => $request->url() === 'https://api.line.me/v2/bot/message/push'
            && $request->header('Authorization') === ['Bearer token-1']
            && $request->data()['to'] === 'U1');
    });
});
