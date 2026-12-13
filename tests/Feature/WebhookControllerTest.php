<?php

declare(strict_types=1);

use Arga\LaravelLine\Data\Source;
use Arga\LaravelLine\Events\LineFollowEvent;
use Arga\LaravelLine\Events\LineJoinEvent;
use Arga\LaravelLine\Events\LineLeaveEvent;
use Arga\LaravelLine\Events\LineMessageReceived;
use Arga\LaravelLine\Events\LinePostbackEvent;
use Arga\LaravelLine\Events\LineUnfollowEvent;
use Arga\LaravelLine\Events\LineWebhookReceived;
use Arga\LaravelLine\Http\Controllers\LineWebhookController;
use Arga\LaravelLine\Tests\TestCase;
use Arga\LaravelLine\Webhook\SignatureValidator;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;

const WEBHOOK_PACKAGE_EVENTS = [
    LineWebhookReceived::class,
    LineMessageReceived::class,
    LineFollowEvent::class,
    LineUnfollowEvent::class,
    LinePostbackEvent::class,
    LineJoinEvent::class,
    LineLeaveEvent::class,
];

const WEBHOOK_TYPED_EVENTS = [
    LineMessageReceived::class,
    LineFollowEvent::class,
    LineUnfollowEvent::class,
    LinePostbackEvent::class,
    LineJoinEvent::class,
    LineLeaveEvent::class,
];

const WEBHOOK_DEST = 'U8e742f61d673b39c7fff3cecb7536ef0';

/**
 * A LINE event of the given type, with LINE's own sample values.
 *
 * @return array<string, mixed>
 */
function webhookLineEvent(string $type): array
{
    $base = [
        'type' => $type,
        'mode' => 'active',
        'timestamp' => 1462629479859,
        'webhookEventId' => '01FZ74A0TDDPYRVKNK77XKC3ZR',
        'deliveryContext' => ['isRedelivery' => false],
    ];

    return match ($type) {
        'message' => $base + [
            'replyToken' => 'nHuyWiB7yP5Zw52FIkcQobQuGDXCTA',
            'source' => ['type' => 'group', 'groupId' => 'Ca56f94637c', 'userId' => 'U4af4980629'],
            'message' => ['id' => '444573844083572737', 'type' => 'text', 'quoteToken' => 'q3Plxr4AgKd', 'text' => 'Good Morning'],
        ],
        'follow' => $base + [
            'replyToken' => '85cbe770fa8b4f45bbe077b1d4be4a36',
            'source' => ['type' => 'user', 'userId' => 'U3d3edab4f36c6292e6d8a8131f141b8b'],
            'follow' => ['isUnblocked' => false],
        ],
        'unfollow' => $base + ['source' => ['type' => 'user', 'userId' => 'U3d3edab4f36c6292e6d8a8131f141b8b']],
        'postback' => $base + [
            'replyToken' => 'b60d432864f44d079f6d8efe86cf404b',
            'source' => ['type' => 'user', 'userId' => 'U91eeaf62d'],
            'postback' => ['data' => 'storeId=12345', 'params' => ['datetime' => '2017-12-25T01:00']],
        ],
        'join' => $base + ['replyToken' => '0f3779fba3b349968c5d07db31eab56f', 'source' => ['type' => 'group', 'groupId' => 'C4af4980629']],
        'leave' => $base + ['source' => ['type' => 'room', 'roomId' => 'R4af4980629']],
        'unsend' => $base + ['source' => ['type' => 'user', 'userId' => 'U1'], 'unsend' => ['messageId' => '1']],
        default => $base + ['source' => ['type' => 'user', 'userId' => 'U1']],
    };
}

/**
 * @param  list<mixed>  $events
 */
function webhookBody(array $events, ?string $destination = WEBHOOK_DEST): string
{
    return json_encode(array_filter(['destination' => $destination, 'events' => $events], static fn ($v) => $v !== null), JSON_THROW_ON_ERROR);
}

/**
 * Posts a body with a valid signature, or the given one.
 */
function webhookSend(string $body, ?string $signature = null, string $uri = 'line/webhook'): TestResponse
{
    $signature ??= (new SignatureValidator(TestCase::CHANNEL_SECRET))->sign($body);

    return test()->call('POST', $uri, [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_LINE_SIGNATURE' => $signature], $body);
}

function webhookAssertNoneDispatched(): void
{
    foreach (WEBHOOK_PACKAGE_EVENTS as $class) {
        Event::assertNotDispatched($class);
    }
}

beforeEach(function () {
    Route::lineWebhook('line/webhook');
});

it('answers LINE verify requests and fires nothing', function () {
    Event::fake(WEBHOOK_PACKAGE_EVENTS);

    $response = webhookSend(webhookBody([]));

    expect($response->getStatusCode())->toBe(200)
        ->and($response->getContent())->toBe('');
    webhookAssertNoneDispatched();
});

it('fires the typed event and the catch-all event for each type', function (string $type, string $class) {
    Event::fake(WEBHOOK_PACKAGE_EVENTS);

    webhookSend(webhookBody([webhookLineEvent($type)]))->assertOk();

    Event::assertDispatchedTimes(LineWebhookReceived::class, 1);
    Event::assertDispatchedTimes($class, 1);
    foreach (array_diff(WEBHOOK_TYPED_EVENTS, [$class]) as $other) {
        Event::assertNotDispatched($other);
    }
    Event::assertDispatched(LineWebhookReceived::class, fn (LineWebhookReceived $e) => $e->type === $type
        && $e->destination === WEBHOOK_DEST
        && $e->payload === webhookLineEvent($type));
    Event::assertDispatched($class, fn (object $e) => $e->destination === WEBHOOK_DEST
        && $e->webhookEventId === '01FZ74A0TDDPYRVKNK77XKC3ZR'
        && $e->timestamp === 1462629479859
        && $e->payload === webhookLineEvent($type));
})->with([
    'message' => ['message', LineMessageReceived::class],
    'follow' => ['follow', LineFollowEvent::class],
    'unfollow' => ['unfollow', LineUnfollowEvent::class],
    'postback' => ['postback', LinePostbackEvent::class],
    'join' => ['join', LineJoinEvent::class],
    'leave' => ['leave', LineLeaveEvent::class],
]);

it('fills the typed events from the payload', function () {
    Event::fake(WEBHOOK_PACKAGE_EVENTS);

    webhookSend(webhookBody([
        webhookLineEvent('message'),
        webhookLineEvent('postback'),
        webhookLineEvent('join'),
    ]))->assertOk();

    Event::assertDispatched(LineMessageReceived::class, fn (LineMessageReceived $e) => $e->text === 'Good Morning'
        && $e->messageId === '444573844083572737'
        && $e->replyToken === 'nHuyWiB7yP5Zw52FIkcQobQuGDXCTA'
        && $e->source->id() === 'Ca56f94637c');
    Event::assertDispatched(LinePostbackEvent::class, fn (LinePostbackEvent $e) => $e->data === 'storeId=12345'
        && $e->params === ['datetime' => '2017-12-25T01:00']);
    Event::assertDispatched(LineJoinEvent::class, fn (LineJoinEvent $e) => $e->source->isGroup() && $e->replyToken === '0f3779fba3b349968c5d07db31eab56f');
});

it('fires the catch-all event for every entry and typed events only for known types', function () {
    Event::fake(WEBHOOK_PACKAGE_EVENTS);

    webhookSend(webhookBody([
        webhookLineEvent('message'),
        webhookLineEvent('unsend'),
        webhookLineEvent('follow'),
        webhookLineEvent('memberJoined'),
        webhookLineEvent('somethingNew'),
    ]))->assertOk();

    Event::assertDispatchedTimes(LineWebhookReceived::class, 5);
    Event::assertDispatchedTimes(LineMessageReceived::class, 1);
    Event::assertDispatchedTimes(LineFollowEvent::class, 1);
    foreach ([LineUnfollowEvent::class, LinePostbackEvent::class, LineJoinEvent::class, LineLeaveEvent::class] as $class) {
        Event::assertNotDispatched($class);
    }
    Event::assertDispatched(LineWebhookReceived::class, fn (LineWebhookReceived $e) => $e->type === 'somethingNew');
});

it('fires the catch-all event before the typed event, in body order', function () {
    $fired = [];
    foreach (WEBHOOK_PACKAGE_EVENTS as $class) {
        Event::listen($class, function (object $event) use (&$fired) {
            $fired[] = $event::class.':'.($event instanceof LineWebhookReceived ? $event->type : $event->payload['type']);
        });
    }

    webhookSend(webhookBody([webhookLineEvent('message'), webhookLineEvent('unsend'), webhookLineEvent('leave'), webhookLineEvent('postback')]))->assertOk();

    expect($fired)->toBe([
        LineWebhookReceived::class.':message',
        LineMessageReceived::class.':message',
        LineWebhookReceived::class.':unsend',
        LineWebhookReceived::class.':leave',
        LineLeaveEvent::class.':leave',
        LineWebhookReceived::class.':postback',
        LinePostbackEvent::class.':postback',
    ]);
});

it('answers 200 and fires nothing when there is nothing to fire', function (string $body) {
    Event::fake(WEBHOOK_PACKAGE_EVENTS);

    $response = webhookSend($body);

    expect($response->getStatusCode())->toBe(200)
        ->and($response->getContent())->toBe('');
    webhookAssertNoneDispatched();
})->with([
    'invalid json' => ['{not json'],
    'empty body' => [''],
    'json string' => ['"hello"'],
    'json number' => ['5'],
    'no events key' => ['{"destination":"U1"}'],
    'events is a string' => ['{"destination":"U1","events":"nope"}'],
    'events is null' => ['{"destination":"U1","events":null}'],
    'events is an object without entries' => ['{"destination":"U1","events":{}}'],
]);

it('skips entries that are not objects', function () {
    Event::fake(WEBHOOK_PACKAGE_EVENTS);

    webhookSend(webhookBody(['text', 5, null, true, webhookLineEvent('follow')]))->assertOk();

    Event::assertDispatchedTimes(LineWebhookReceived::class, 1);
    Event::assertDispatchedTimes(LineFollowEvent::class, 1);
});

it('passes a missing or wrong destination as null', function (?string $destination, string $json) {
    Event::fake(WEBHOOK_PACKAGE_EVENTS);

    webhookSend($json)->assertOk();

    Event::assertDispatched(LineFollowEvent::class, fn (LineFollowEvent $e) => $e->destination === $destination);
    Event::assertDispatched(LineWebhookReceived::class, fn (LineWebhookReceived $e) => $e->destination === $destination);
})->with([
    'missing' => [null, '{"events":[{"type":"follow"}]}'],
    'empty' => [null, '{"destination":"","events":[{"type":"follow"}]}'],
    'not a string' => [null, '{"destination":5,"events":[{"type":"follow"}]}'],
    'present' => ['U1', '{"destination":"U1","events":[{"type":"follow"}]}'],
]);

it('keeps a standby event without reply token', function () {
    Event::fake(WEBHOOK_PACKAGE_EVENTS);
    $event = webhookLineEvent('message');
    $event['mode'] = 'standby';
    unset($event['replyToken']);

    webhookSend(webhookBody([$event]))->assertOk();

    Event::assertDispatched(LineMessageReceived::class, fn (LineMessageReceived $e) => $e->mode === 'standby' && $e->replyToken === null);
});

it('checks the signature even on a route without the middleware', function () {
    Route::post('plain', LineWebhookController::class);
    Event::fake(WEBHOOK_PACKAGE_EVENTS);
    $body = webhookBody([webhookLineEvent('follow')]);

    webhookSend($body, 'bm90LXRoZS1zaWduYXR1cmU=', 'plain')->assertStatus(401);
    webhookAssertNoneDispatched();

    webhookSend($body, null, 'plain')->assertOk();
    Event::assertDispatchedTimes(LineFollowEvent::class, 1);
});

it('works with the middleware and the controller together', function () {
    Route::post('both', LineWebhookController::class)->middleware('line.signature');
    Event::fake(WEBHOOK_PACKAGE_EVENTS);

    webhookSend(webhookBody([webhookLineEvent('follow')]), null, 'both')->assertOk();

    Event::assertDispatchedTimes(LineFollowEvent::class, 1);
    Event::assertDispatchedTimes(LineWebhookReceived::class, 1);
});

it('rejects a missing header on the webhook route', function () {
    Event::fake(WEBHOOK_PACKAGE_EVENTS);

    test()->call('POST', 'line/webhook', [], [], [], ['CONTENT_TYPE' => 'application/json'], webhookBody([webhookLineEvent('follow')]))
        ->assertStatus(400);

    webhookAssertNoneDispatched();
});

it('answers 500 and fires nothing when the channel secret is missing', function () {
    config()->set('laravel-line.webhook.channel_secret', null);
    Event::fake(WEBHOOK_PACKAGE_EVENTS);
    $body = webhookBody([webhookLineEvent('follow')]);

    webhookSend($body, (new SignatureValidator(TestCase::CHANNEL_SECRET))->sign($body))->assertStatus(500);

    webhookAssertNoneDispatched();
});

it('reports a failing listener, keeps firing the other events and answers 200', function () {
    Exceptions::fake();
    $joined = [];
    Event::listen(LineWebhookReceived::class, function (LineWebhookReceived $event) {
        if ($event->type === 'follow') {
            throw new RuntimeException('listener failed');
        }
    });
    Event::listen(LineJoinEvent::class, function (LineJoinEvent $event) use (&$joined) {
        $joined[] = $event;
    });

    webhookSend(webhookBody([webhookLineEvent('follow'), webhookLineEvent('join')]))->assertOk();

    expect($joined)->toHaveCount(1);
    Exceptions::assertReported(RuntimeException::class);
});

it('does not stop at a failing typed listener', function () {
    Exceptions::fake();
    $messages = [];
    Event::listen(LineFollowEvent::class, function () {
        throw new RuntimeException('typed listener failed');
    });
    Event::listen(LineMessageReceived::class, function (LineMessageReceived $event) use (&$messages) {
        $messages[] = $event->text;
    });

    webhookSend(webhookBody([webhookLineEvent('follow'), webhookLineEvent('message')]))->assertOk();

    expect($messages)->toBe(['Good Morning']);
    Exceptions::assertReported(RuntimeException::class);
});

it('has a source on message events', function () {
    Event::fake(WEBHOOK_PACKAGE_EVENTS);

    webhookSend(webhookBody([webhookLineEvent('message')]))->assertOk();

    Event::assertDispatched(LineMessageReceived::class, fn (LineMessageReceived $e) => $e->source == new Source('group', 'U4af4980629', 'Ca56f94637c'));
});
