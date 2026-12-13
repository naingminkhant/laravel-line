<?php

declare(strict_types=1);

use Arga\LaravelLine\Contracts\MessagingManager;
use Arga\LaravelLine\Data\MessageQuota;
use Arga\LaravelLine\Data\QuotaConsumption;
use Arga\LaravelLine\Data\SendResult;
use Arga\LaravelLine\Enums\QuotaType;
use Arga\LaravelLine\Facades\LineMessaging;
use Arga\LaravelLine\Messages\StickerMessage;
use Arga\LaravelLine\Messages\TextMessage;
use Arga\LaravelLine\Tests\TestCase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

const MESSAGING_API = 'https://api.line.me';

const MESSAGING_REQUEST_ID = '123e4567-e89b-12d3-a456-426655440002';

function messagingSent(): array
{
    return ['sentMessages' => [['id' => '461230966842064897', 'quoteToken' => 'IStG5h1Tz7b...']]];
}

function messagingFake(string $path, array $body, int $status = 200, bool $withRequestId = true): void
{
    Http::fake([
        MESSAGING_API.$path => Http::response(
            $body,
            $status,
            $withRequestId ? ['x-line-request-id' => MESSAGING_REQUEST_ID] : [],
        ),
    ]);
}

function messagingAssertSent(string $method, string $path, ?array $body, ?string $retryKey = null): void
{
    Http::assertSentCount(1);
    Http::assertSent(static function (Request $request) use ($method, $path, $body, $retryKey): bool {
        return $request->method() === $method
            && $request->url() === MESSAGING_API.$path
            && $request->header('Authorization') === ['Bearer '.TestCase::CHANNEL_ACCESS_TOKEN]
            && $request->header('Content-Type') === ['application/json']
            && $request->header('Accept') === ['application/json']
            && $request->header('X-Line-Retry-Key') === ($retryKey === null ? [] : [$retryKey])
            && ($body === null || $request->data() === $body);
    });
}

function messagingAssertSentResult(SendResult $result): void
{
    expect($result->sentMessages)->toHaveCount(1)
        ->and($result->sentMessages[0]->id)->toBe('461230966842064897')
        ->and($result->sentMessages[0]->quoteToken)->toBe('IStG5h1Tz7b...')
        ->and($result->requestId)->toBe(MESSAGING_REQUEST_ID)
        ->and($result->acceptedRequestId)->toBeNull()
        ->and($result->wasAlreadyAccepted())->toBeFalse();
}

describe('reply', function () {
    it('replies with the reply token and messages', function () {
        messagingFake('/v2/bot/message/reply', messagingSent());

        $result = LineMessaging::reply('nHuyWiB7yP5Zw52FIkcQobQuGDXCTA', [new TextMessage('Hello')]);

        messagingAssertSentResult($result);
        messagingAssertSent('POST', '/v2/bot/message/reply', [
            'replyToken' => 'nHuyWiB7yP5Zw52FIkcQobQuGDXCTA',
            'messages' => [['type' => 'text', 'text' => 'Hello']],
        ]);
    });

    it('sends notificationDisabled only when true', function (bool $disabled, array $extra) {
        messagingFake('/v2/bot/message/reply', messagingSent());

        LineMessaging::reply('token', [new TextMessage('Hi')], $disabled);

        messagingAssertSent('POST', '/v2/bot/message/reply', [
            'replyToken' => 'token',
            'messages' => [['type' => 'text', 'text' => 'Hi']],
            ...$extra,
        ]);
    })->with([
        'enabled' => [false, []],
        'disabled' => [true, ['notificationDisabled' => true]],
    ]);

    it('never sends a retry key', function () {
        messagingFake('/v2/bot/message/reply', messagingSent());

        LineMessaging::reply('token', [new TextMessage('Hi')]);

        Http::assertSent(static fn (Request $request): bool => ! $request->hasHeader('X-Line-Retry-Key'));
    });

    it('works through the contract', function () {
        messagingFake('/v2/bot/message/reply', messagingSent());

        $result = app(MessagingManager::class)->reply('token', [new TextMessage('Hi')]);

        messagingAssertSentResult($result);
    });
});

describe('push', function () {
    it('pushes messages to a recipient', function () {
        messagingFake('/v2/bot/message/push', messagingSent());

        $result = LineMessaging::push('U4af4980629', [new TextMessage('Hello')]);

        messagingAssertSentResult($result);
        messagingAssertSent('POST', '/v2/bot/message/push', [
            'to' => 'U4af4980629',
            'messages' => [['type' => 'text', 'text' => 'Hello']],
        ]);
    });

    it('sends the retry key as the X-Line-Retry-Key header', function () {
        messagingFake('/v2/bot/message/push', messagingSent());
        $key = '123e4567-e89b-42d3-a456-426655440000';

        LineMessaging::push('U4af4980629', [new TextMessage('Hello')], $key);

        messagingAssertSent('POST', '/v2/bot/message/push', [
            'to' => 'U4af4980629',
            'messages' => [['type' => 'text', 'text' => 'Hello']],
        ], $key);
    });

    it('sends notificationDisabled when true', function () {
        messagingFake('/v2/bot/message/push', messagingSent());

        LineMessaging::push('U4af4980629', [new TextMessage('Hello')], notificationDisabled: true);

        messagingAssertSent('POST', '/v2/bot/message/push', [
            'to' => 'U4af4980629',
            'messages' => [['type' => 'text', 'text' => 'Hello']],
            'notificationDisabled' => true,
        ]);
    });

    it('works through the contract', function () {
        messagingFake('/v2/bot/message/push', messagingSent());

        $result = app(MessagingManager::class)->push('U4af4980629', [new TextMessage('Hello')]);

        messagingAssertSentResult($result);
    });
});

describe('multicast', function () {
    it('sends to several recipients and has no sent messages', function () {
        messagingFake('/v2/bot/message/multicast', []);

        $result = LineMessaging::multicast(['U1', 'U2'], [new TextMessage('Hello')]);

        expect($result->sentMessages)->toBe([])
            ->and($result->requestId)->toBe(MESSAGING_REQUEST_ID);
        messagingAssertSent('POST', '/v2/bot/message/multicast', [
            'to' => ['U1', 'U2'],
            'messages' => [['type' => 'text', 'text' => 'Hello']],
        ]);
    });

    it('sends the retry key and notificationDisabled', function () {
        messagingFake('/v2/bot/message/multicast', []);
        $key = '123e4567-e89b-42d3-a456-426655440000';

        LineMessaging::multicast(['U1'], [new TextMessage('Hello')], $key, true);

        messagingAssertSent('POST', '/v2/bot/message/multicast', [
            'to' => ['U1'],
            'messages' => [['type' => 'text', 'text' => 'Hello']],
            'notificationDisabled' => true,
        ], $key);
    });

    it('sends a list even when the IDs have keys', function () {
        messagingFake('/v2/bot/message/multicast', []);

        LineMessaging::multicast(['a' => 'U1', 'b' => 'U2'], [new TextMessage('Hello')]);

        messagingAssertSent('POST', '/v2/bot/message/multicast', [
            'to' => ['U1', 'U2'],
            'messages' => [['type' => 'text', 'text' => 'Hello']],
        ]);
    });

    it('accepts 500 recipients', function () {
        messagingFake('/v2/bot/message/multicast', []);
        $to = array_map(static fn (int $i): string => 'U'.$i, range(1, 500));

        LineMessaging::multicast($to, [new TextMessage('Hello')]);

        messagingAssertSent('POST', '/v2/bot/message/multicast', [
            'to' => $to,
            'messages' => [['type' => 'text', 'text' => 'Hello']],
        ]);
    });
});

describe('broadcast', function () {
    it('broadcasts messages', function () {
        messagingFake('/v2/bot/message/broadcast', []);

        $result = LineMessaging::broadcast([new TextMessage('Hello')]);

        expect($result->sentMessages)->toBe([])
            ->and($result->requestId)->toBe(MESSAGING_REQUEST_ID);
        messagingAssertSent('POST', '/v2/bot/message/broadcast', [
            'messages' => [['type' => 'text', 'text' => 'Hello']],
        ]);
    });

    it('sends the retry key and notificationDisabled', function () {
        messagingFake('/v2/bot/message/broadcast', []);
        $key = '123e4567-e89b-42d3-a456-426655440000';

        app(MessagingManager::class)->broadcast([new TextMessage('Hello')], $key, true);

        messagingAssertSent('POST', '/v2/bot/message/broadcast', [
            'messages' => [['type' => 'text', 'text' => 'Hello']],
            'notificationDisabled' => true,
        ], $key);
    });
});

describe('messages', function () {
    it('mixes message objects and raw LINE arrays', function () {
        messagingFake('/v2/bot/message/push', messagingSent());
        $image = [
            'type' => 'image',
            'originalContentUrl' => 'https://example.com/original.jpg',
            'previewImageUrl' => 'https://example.com/preview.jpg',
        ];

        LineMessaging::push('U1', [
            new TextMessage('Look', 'quote-token-1'),
            $image,
            new StickerMessage('446', '1988', 'quote-token-2'),
            ['type' => 'text', 'text' => 'raw', 'quoteToken' => 'quote-token-3'],
        ]);

        messagingAssertSent('POST', '/v2/bot/message/push', [
            'to' => 'U1',
            'messages' => [
                ['type' => 'text', 'text' => 'Look', 'quoteToken' => 'quote-token-1'],
                $image,
                ['type' => 'sticker', 'packageId' => '446', 'stickerId' => '1988', 'quoteToken' => 'quote-token-2'],
                ['type' => 'text', 'text' => 'raw', 'quoteToken' => 'quote-token-3'],
            ],
        ]);
    });

    it('sends five messages', function () {
        messagingFake('/v2/bot/message/broadcast', []);
        $messages = array_map(static fn (int $i): TextMessage => new TextMessage('m'.$i), range(1, 5));

        LineMessaging::broadcast($messages);

        messagingAssertSent('POST', '/v2/bot/message/broadcast', [
            'messages' => array_map(static fn (TextMessage $m): array => $m->toArray(), $messages),
        ]);
    });
});

describe('showLoadingAnimation', function () {
    it('starts the animation for 20 seconds by default', function () {
        messagingFake('/v2/bot/chat/loading/start', [], 202);

        LineMessaging::showLoadingAnimation('U4af4980629');

        messagingAssertSent('POST', '/v2/bot/chat/loading/start', ['chatId' => 'U4af4980629', 'loadingSeconds' => 20]);
    });

    it('starts the animation for the given seconds', function () {
        messagingFake('/v2/bot/chat/loading/start', [], 202);

        app(MessagingManager::class)->showLoadingAnimation('U4af4980629', 45);

        messagingAssertSent('POST', '/v2/bot/chat/loading/start', ['chatId' => 'U4af4980629', 'loadingSeconds' => 45]);
    });
});

describe('markAsRead', function () {
    it('marks the chat as read', function () {
        messagingFake('/v2/bot/chat/markAsRead', []);

        LineMessaging::markAsRead('mark-token');

        messagingAssertSent('POST', '/v2/bot/chat/markAsRead', ['markAsReadToken' => 'mark-token']);
    });
});

describe('quota', function () {
    it('gets a limited quota', function () {
        messagingFake('/v2/bot/message/quota', ['type' => 'limited', 'value' => 1000]);

        $quota = LineMessaging::getQuota();

        expect($quota)->toBeInstanceOf(MessageQuota::class)
            ->and($quota->type)->toBe(QuotaType::Limited)
            ->and($quota->value)->toBe(1000)
            ->and($quota->isLimited())->toBeTrue();
        messagingAssertSent('GET', '/v2/bot/message/quota', null);
    });

    it('gets a quota without a limit', function () {
        messagingFake('/v2/bot/message/quota', ['type' => 'none']);

        $quota = app(MessagingManager::class)->getQuota();

        expect($quota->type)->toBe(QuotaType::None)
            ->and($quota->value)->toBeNull()
            ->and($quota->isLimited())->toBeFalse();
    });

    it('gets the quota consumption', function () {
        messagingFake('/v2/bot/message/quota/consumption', ['totalUsage' => 500]);

        $consumption = LineMessaging::getQuotaConsumption();

        expect($consumption)->toBeInstanceOf(QuotaConsumption::class)
            ->and($consumption->totalUsage)->toBe(500);
        messagingAssertSent('GET', '/v2/bot/message/quota/consumption', null);
    });
});

describe('retryKey', function () {
    it('makes a UUID v4', function () {
        $key = LineMessaging::retryKey();

        expect(Str::isUuid($key))->toBeTrue()
            ->and($key[14])->toBe('4');
    });

    it('makes a new key on every call', function () {
        expect(LineMessaging::retryKey())->not->toBe(LineMessaging::retryKey());
    });

    it('can be used as a push retry key', function () {
        messagingFake('/v2/bot/message/push', messagingSent());
        $key = LineMessaging::retryKey();

        LineMessaging::push('U1', [new TextMessage('Hello')], $key);

        messagingAssertSent('POST', '/v2/bot/message/push', null, $key);
    });
});
