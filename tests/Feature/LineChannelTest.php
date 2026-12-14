<?php

declare(strict_types=1);

use Arga\LaravelLine\Data\SendResult;
use Arga\LaravelLine\Exceptions\LineApiException;
use Arga\LaravelLine\Messages\Actions\MessageAction;
use Arga\LaravelLine\Messages\QuickReply;
use Arga\LaravelLine\Messages\StickerMessage;
use Arga\LaravelLine\Messages\TextMessage;
use Arga\LaravelLine\Notifications\LineChannel;
use Arga\LaravelLine\Notifications\LineNotificationMessage;
use Arga\LaravelLine\Tests\Fixtures\BareNotifiable;
use Arga\LaravelLine\Tests\Fixtures\LineNotification;
use Arga\LaravelLine\Tests\Fixtures\LineUser;
use Arga\LaravelLine\Tests\Fixtures\NoToLineNotification;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Notifications\ChannelManager;
use Illuminate\Notifications\Events\NotificationSent;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

function channelFake(): void
{
    Http::fake(['api.line.me/*' => Http::response(['sentMessages' => []], 200, ['x-line-request-id' => 'req-1'])]);
}

function channelAssertSent(string $path, array $body): void
{
    Http::assertSentCount(1);
    Http::assertSent(fn (Request $request): bool => $request->url() === 'https://api.line.me'.$path && $request->data() === $body);
}

function channelHello(): array
{
    return ['type' => 'text', 'text' => 'Hello'];
}

beforeEach(fn () => channelFake());

it('registers the line driver', function () {
    expect(app(ChannelManager::class)->driver('line'))->toBeInstanceOf(LineChannel::class);
});

it('pushes through via line', function () {
    (new LineUser('U1'))->notify(new LineNotification(TextMessage::make('Hello')));

    channelAssertSent('/v2/bot/message/push', ['to' => 'U1', 'messages' => [channelHello()]]);
});

it('pushes through via LineChannel::class', function () {
    (new LineUser('U1'))->notify(new LineNotification(TextMessage::make('Hello'), [LineChannel::class]));

    channelAssertSent('/v2/bot/message/push', ['to' => 'U1', 'messages' => [channelHello()]]);
});

it('sends to an on-demand route', function () {
    Notification::route('line', 'U9')->notify(new LineNotification('Hello'));

    channelAssertSent('/v2/bot/message/push', ['to' => 'U9', 'messages' => [channelHello()]]);
});

describe('toLine() return types', function () {
    it('sends a value of each supported type', function (mixed $payload, array $messages) {
        (new LineUser('U1'))->notify(new LineNotification($payload));

        channelAssertSent('/v2/bot/message/push', ['to' => 'U1', 'messages' => $messages]);
    })->with([
        'message' => [fn () => TextMessage::make('Hello'), [['type' => 'text', 'text' => 'Hello']]],
        'string' => ['Hello', [['type' => 'text', 'text' => 'Hello']]],
        'raw array' => [['type' => 'text', 'text' => 'raw'], [['type' => 'text', 'text' => 'raw']]],
        'list' => [
            fn () => [TextMessage::make('a'), StickerMessage::make('446', '1988'), ['type' => 'text', 'text' => 'c'], 'd'],
            [
                ['type' => 'text', 'text' => 'a'],
                ['type' => 'sticker', 'packageId' => '446', 'stickerId' => '1988'],
                ['type' => 'text', 'text' => 'c'],
                ['type' => 'text', 'text' => 'd'],
            ],
        ],
        'notification message' => [
            fn () => LineNotificationMessage::make('a', 'b'),
            [['type' => 'text', 'text' => 'a'], ['type' => 'text', 'text' => 'b']],
        ],
    ]);

    it('serializes a quick reply', function () {
        $message = TextMessage::make('Pick')->quickReply(QuickReply::make()->addAction(MessageAction::make('Yes')));

        (new LineUser('U1'))->notify(new LineNotification($message));

        Http::assertSent(fn (Request $r): bool => $r->data()['messages'][0]['quickReply']['items'][0]['action']['label'] === 'Yes');
    });

    it('sends nothing for null, an empty list or an empty message', function (mixed $payload) {
        $result = app(LineChannel::class)->send(new LineUser('U1'), new LineNotification($payload));

        expect($result)->toBeNull();
        Http::assertNothingSent();
    })->with([
        'null' => [null],
        'empty list' => [[]],
        'empty notification message' => [fn () => new LineNotificationMessage],
    ]);

    it('rejects a return value of another type', function (mixed $payload) {
        (new LineUser('U1'))->notify(new LineNotification($payload));
    })->throws(InvalidArgumentException::class, 'must return a message')->with([
        'int' => [5],
        'object' => [fn () => new stdClass],
        'bool' => [true],
    ]);

    it('rejects a raw array without a type', function () {
        (new LineUser('U1'))->notify(new LineNotification(['text' => 'x']));
    })->throws(InvalidArgumentException::class, 'needs a "type"');

    it('names the notification when toLine() is missing', function () {
        (new LineUser('U1'))->notify(new NoToLineNotification);
    })->throws(LogicException::class, NoToLineNotification::class);
});

describe('recipients', function () {
    it('lets to() override the route with a string', function () {
        (new LineUser('U1'))->notify(new LineNotification(LineNotificationMessage::make('Hello')->to('U2')));

        channelAssertSent('/v2/bot/message/push', ['to' => 'U2', 'messages' => [channelHello()]]);
    });

    it('lets to() override the route with an array', function () {
        (new LineUser('U1'))->notify(new LineNotification(LineNotificationMessage::make('Hello')->to(['U2', 'U3'])));

        channelAssertSent('/v2/bot/message/multicast', ['to' => ['U2', 'U3'], 'messages' => [channelHello()]]);
    });

    it('multicasts to an array route, dropping blanks and duplicates and keeping order', function () {
        (new LineUser(['U3', '', 'U1', ' ', 'U3', 'U2', 'U1', 5, null]))->notify(new LineNotification('Hello'));

        channelAssertSent('/v2/bot/message/multicast', ['to' => ['U3', 'U1', 'U2'], 'messages' => [channelHello()]]);
    });

    it('multicasts to an iterable route', function () {
        (new LineUser(new ArrayIterator(['U1', 'U2'])))->notify(new LineNotification('Hello'));

        channelAssertSent('/v2/bot/message/multicast', ['to' => ['U1', 'U2'], 'messages' => [channelHello()]]);
    });

    it('sends a single-element array route as a multicast', function () {
        (new LineUser(['U1']))->notify(new LineNotification('Hello'));

        channelAssertSent('/v2/bot/message/multicast', ['to' => ['U1'], 'messages' => [channelHello()]]);
    });

    it('sends nothing without a usable recipient', function (mixed $route) {
        $result = app(LineChannel::class)->send(new LineUser($route), new LineNotification('Hello'));

        expect($result)->toBeNull();
        Http::assertNothingSent();
    })->with([
        'null' => [null],
        'empty string' => [''],
        'spaces' => ['  '],
        'empty array' => [[]],
        'blank array' => [['', ' ']],
        'int' => [5],
    ]);

    it('sends nothing, without an error, through notify() when there is no route', function () {
        (new LineUser(null))->notify(new LineNotification('Hello'));

        Http::assertNothingSent();
    });

    it('sends nothing to a notifiable without routeNotificationFor()', function () {
        $result = app(LineChannel::class)->send(new BareNotifiable, new LineNotification('Hello'));

        expect($result)->toBeNull();
        Http::assertNothingSent();
    });

    it('uses to() even for a notifiable without routeNotificationFor()', function () {
        $result = app(LineChannel::class)->send(
            new BareNotifiable,
            new LineNotification(LineNotificationMessage::make('Hello')->to('U5')),
        );

        expect($result)->toBeInstanceOf(SendResult::class);
        channelAssertSent('/v2/bot/message/push', ['to' => 'U5', 'messages' => [channelHello()]]);
    });

    it('sends nothing when to() is blank', function () {
        (new LineUser('U1'))->notify(new LineNotification(LineNotificationMessage::make('Hello')->to('  ')));

        Http::assertNothingSent();
    });
});

describe('options', function () {
    it('sends notificationDisabled', function () {
        (new LineUser('U1'))->notify(new LineNotification(LineNotificationMessage::make('Hello')->notificationDisabled()));

        channelAssertSent('/v2/bot/message/push', [
            'to' => 'U1', 'messages' => [channelHello()], 'notificationDisabled' => true,
        ]);
    });

    it('sends notificationDisabled on a multicast', function () {
        (new LineUser(['U1', 'U2']))->notify(new LineNotification(LineNotificationMessage::make('Hello')->notificationDisabled()));

        Http::assertSent(fn (Request $r): bool => $r->data()['notificationDisabled'] === true);
    });

    it('sends no retry key by default', function () {
        (new LineUser('U1'))->notify(new LineNotification('Hello'));

        Http::assertSent(fn (Request $r): bool => ! $r->hasHeader('X-Line-Retry-Key'));
    });

    it('sends the given retry key', function () {
        $key = '123e4567-e89b-42d3-a456-426655440000';

        (new LineUser('U1'))->notify(new LineNotification(LineNotificationMessage::make('Hello')->retryKey($key)));

        Http::assertSent(fn (Request $r): bool => $r->header('X-Line-Retry-Key') === [$key]);
    });

    it('sends the given retry key on a multicast', function () {
        $key = '123e4567-e89b-42d3-a456-426655440000';

        (new LineUser(['U1', 'U2']))->notify(new LineNotification(LineNotificationMessage::make('Hello')->retryKey($key)));

        Http::assertSent(fn (Request $r): bool => $r->header('X-Line-Retry-Key') === [$key]);
    });

    it('uses the notification id as the retry key when it is a UUID', function () {
        $id = '123e4567-e89b-42d3-a456-426655440001';
        $notification = new LineNotification(LineNotificationMessage::make('Hello')->retryKey());
        $notification->id = $id;

        (new LineUser('U1'))->notify($notification);

        Http::assertSent(fn (Request $r): bool => $r->header('X-Line-Retry-Key') === [$id]);
    });

    it('uses the id Laravel sets as the retry key', function () {
        $seen = null;
        Event::listen(NotificationSent::class, function (NotificationSent $event) use (&$seen): void {
            $seen = $event->notification->id;
        });

        (new LineUser('U1'))->notify(new LineNotification(LineNotificationMessage::make('Hello')->retryKey()));

        expect(Str::isUuid((string) $seen))->toBeTrue();
        Http::assertSent(fn (Request $r): bool => $r->header('X-Line-Retry-Key') === [$seen]);
    });

    it('falls back to a fresh UUID when the id is not a UUID', function () {
        $channel = app(LineChannel::class);
        $notification = new LineNotification(LineNotificationMessage::make('Hello')->retryKey());
        $notification->id = 'not-a-uuid';

        $channel->send(new LineUser('U1'), $notification);

        Http::assertSent(fn (Request $r): bool => Str::isUuid($r->header('X-Line-Retry-Key')[0] ?? ''));
    });

    it('falls back to a fresh UUID when there is no id', function () {
        $channel = app(LineChannel::class);

        $channel->send(new LineUser('U1'), new LineNotification(LineNotificationMessage::make('Hello')->retryKey()));

        Http::assertSent(fn (Request $r): bool => Str::isUuid($r->header('X-Line-Retry-Key')[0] ?? ''));
    });
});

describe('results and errors', function () {
    it('returns the SendResult from send()', function () {
        $result = app(LineChannel::class)->send(new LineUser('U1'), new LineNotification('Hello'));

        expect($result)->toBeInstanceOf(SendResult::class)
            ->and($result->requestId)->toBe('req-1');
    });

    it('passes the SendResult to NotificationSent as the response', function () {
        $response = null;
        Event::listen(NotificationSent::class, function (NotificationSent $event) use (&$response): void {
            $response = $event->response;
        });

        (new LineUser('U1'))->notify(new LineNotification('Hello'));

        expect($response)->toBeInstanceOf(SendResult::class)
            ->and($response->requestId)->toBe('req-1');
    });

    it('lets a LINE error propagate', function () {
        Http::swap(new Factory);
        Http::fake(['api.line.me/*' => Http::response(['message' => 'The request body has 1 error(s)'], 400)]);

        try {
            (new LineUser('U1'))->notify(new LineNotification('Hello'));
        } catch (LineApiException $e) {
            expect($e->status)->toBe(400)->and($e->getMessage())->toContain('The request body has 1 error(s)');

            return;
        }

        throw new RuntimeException('No exception was thrown.');
    });
});

it('can be faked with Notification::fake() without any HTTP request', function () {
    Notification::fake();
    $user = new LineUser('U1');

    $user->notify(new LineNotification('Hello'));

    Notification::assertSentTo($user, LineNotification::class, fn ($notification, $channels) => in_array('line', $channels, true));
    Http::assertNothingSent();
});
