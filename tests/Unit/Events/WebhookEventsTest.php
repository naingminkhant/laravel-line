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

const WEBHOOK_DESTINATION = 'U8e742f61d673b39c7fff3cecb7536ef0';

function webhookTextEvent(): array
{
    return [
        'replyToken' => 'nHuyWiB7yP5Zw52FIkcQobQuGDXCTA',
        'type' => 'message',
        'mode' => 'active',
        'timestamp' => 1462629479859,
        'source' => ['type' => 'group', 'groupId' => 'Ca56f94637c', 'userId' => 'U4af4980629'],
        'webhookEventId' => '01FZ74A0TDDPYRVKNK77XKC3ZR',
        'deliveryContext' => ['isRedelivery' => false],
        'message' => [
            'id' => '444573844083572737',
            'type' => 'text',
            'quoteToken' => 'q3Plxr4AgKd',
            'markAsReadToken' => '30yhdy232',
            'text' => '@All @example Good Morning!! (love)',
        ],
    ];
}

function webhookFollowEvent(): array
{
    return [
        'replyToken' => '85cbe770fa8b4f45bbe077b1d4be4a36',
        'type' => 'follow',
        'mode' => 'active',
        'timestamp' => 1705891467176,
        'source' => ['type' => 'user', 'userId' => 'U3d3edab4f36c6292e6d8a8131f141b8b'],
        'webhookEventId' => '01HMQGW40RZJPJM3RAJP7BHC2Q',
        'deliveryContext' => ['isRedelivery' => false],
        'follow' => ['isUnblocked' => false],
    ];
}

function webhookPostbackEvent(): array
{
    return [
        'replyToken' => 'b60d432864f44d079f6d8efe86cf404b',
        'type' => 'postback',
        'mode' => 'active',
        'source' => ['userId' => 'U91eeaf62d', 'type' => 'user'],
        'timestamp' => 1513669370317,
        'webhookEventId' => '01FZ74A0TDDPYRVKNK77XKC3ZR',
        'deliveryContext' => ['isRedelivery' => false],
        'postback' => ['data' => 'storeId=12345', 'params' => ['datetime' => '2017-12-25T01:00']],
    ];
}

/**
 * @return array<string, mixed>
 */
function webhookEvent(string $type, array $source = ['type' => 'user', 'userId' => 'U1'], bool $replyToken = false): array
{
    return array_filter([
        'type' => $type,
        'mode' => 'active',
        'timestamp' => 1462629479859,
        'source' => $source,
        'webhookEventId' => '01FZ74A0TDDPYRVKNK77XKC3ZR',
        'deliveryContext' => ['isRedelivery' => false],
        'replyToken' => $replyToken ? 'abc123' : null,
    ]);
}

it('reads a text message', function () {
    $event = LineMessageReceived::fromArray(webhookTextEvent(), WEBHOOK_DESTINATION);

    expect($event->source)->toEqual(new Source('group', 'U4af4980629', 'Ca56f94637c'))
        ->and($event->replyToken)->toBe('nHuyWiB7yP5Zw52FIkcQobQuGDXCTA')
        ->and($event->messageId)->toBe('444573844083572737')
        ->and($event->messageType)->toBe('text')
        ->and($event->text)->toBe('@All @example Good Morning!! (love)')
        ->and($event->quoteToken)->toBe('q3Plxr4AgKd')
        ->and($event->markAsReadToken)->toBe('30yhdy232')
        ->and($event->message)->toBe(webhookTextEvent()['message'])
        ->and($event->timestamp)->toBe(1462629479859)
        ->and($event->mode)->toBe('active')
        ->and($event->webhookEventId)->toBe('01FZ74A0TDDPYRVKNK77XKC3ZR')
        ->and($event->isRedelivery)->toBeFalse()
        ->and($event->destination)->toBe(WEBHOOK_DESTINATION)
        ->and($event->payload)->toBe(webhookTextEvent());
});

it('reads a sticker message without text', function () {
    $event = webhookTextEvent();
    $event['message'] = [
        'id' => '1', 'type' => 'sticker', 'quoteToken' => 'qt', 'markAsReadToken' => 'mt',
        'packageId' => '446', 'stickerId' => '1988',
    ];

    $received = LineMessageReceived::fromArray($event);

    expect($received->messageType)->toBe('sticker')
        ->and($received->text)->toBeNull()
        ->and($received->quoteToken)->toBe('qt')
        ->and($received->message['stickerId'])->toBe('1988')
        ->and($received->destination)->toBeNull();
});

it('reads an audio message without quote token', function () {
    $event = webhookTextEvent();
    $event['message'] = ['id' => '2', 'type' => 'audio', 'duration' => 60000];

    $received = LineMessageReceived::fromArray($event);

    expect($received->messageType)->toBe('audio')
        ->and($received->quoteToken)->toBeNull()
        ->and($received->markAsReadToken)->toBeNull()
        ->and($received->message)->toBe($event['message']);
});

it('reads a follow event', function () {
    $event = LineFollowEvent::fromArray(webhookFollowEvent(), WEBHOOK_DESTINATION);

    expect($event->source)->toEqual(new Source('user', 'U3d3edab4f36c6292e6d8a8131f141b8b'))
        ->and($event->replyToken)->toBe('85cbe770fa8b4f45bbe077b1d4be4a36')
        ->and($event->isUnblocked)->toBeFalse()
        ->and($event->timestamp)->toBe(1705891467176)
        ->and($event->mode)->toBe('active')
        ->and($event->webhookEventId)->toBe('01HMQGW40RZJPJM3RAJP7BHC2Q')
        ->and($event->isRedelivery)->toBeFalse()
        ->and($event->destination)->toBe(WEBHOOK_DESTINATION)
        ->and($event->payload)->toBe(webhookFollowEvent());
});

it('knows a user unblocked the account', function () {
    $data = webhookFollowEvent();
    $data['follow']['isUnblocked'] = true;

    expect(LineFollowEvent::fromArray($data)->isUnblocked)->toBeTrue();
});

it('reads an unfollow event', function () {
    $data = webhookEvent('unfollow');
    $event = LineUnfollowEvent::fromArray($data, WEBHOOK_DESTINATION);

    expect($event->source)->toEqual(new Source('user', 'U1'))
        ->and($event->timestamp)->toBe(1462629479859)
        ->and($event->mode)->toBe('active')
        ->and($event->webhookEventId)->toBe('01FZ74A0TDDPYRVKNK77XKC3ZR')
        ->and($event->isRedelivery)->toBeFalse()
        ->and($event->destination)->toBe(WEBHOOK_DESTINATION)
        ->and($event->payload)->toBe($data);
});

it('reads a postback event', function () {
    $event = LinePostbackEvent::fromArray(webhookPostbackEvent(), WEBHOOK_DESTINATION);

    expect($event->source)->toEqual(new Source('user', 'U91eeaf62d'))
        ->and($event->replyToken)->toBe('b60d432864f44d079f6d8efe86cf404b')
        ->and($event->data)->toBe('storeId=12345')
        ->and($event->params)->toBe(['datetime' => '2017-12-25T01:00'])
        ->and($event->timestamp)->toBe(1513669370317)
        ->and($event->mode)->toBe('active')
        ->and($event->webhookEventId)->toBe('01FZ74A0TDDPYRVKNK77XKC3ZR')
        ->and($event->isRedelivery)->toBeFalse()
        ->and($event->destination)->toBe(WEBHOOK_DESTINATION)
        ->and($event->payload)->toBe(webhookPostbackEvent());
});

it('reads a postback without params', function () {
    $data = webhookPostbackEvent();
    unset($data['postback']['params']);

    expect(LinePostbackEvent::fromArray($data)->params)->toBe([]);
});

it('reads a join event', function () {
    $data = webhookEvent('join', ['type' => 'room', 'roomId' => 'R1'], replyToken: true);
    $event = LineJoinEvent::fromArray($data, WEBHOOK_DESTINATION);

    expect($event->source)->toEqual(new Source('room', roomId: 'R1'))
        ->and($event->replyToken)->toBe('abc123')
        ->and($event->timestamp)->toBe(1462629479859)
        ->and($event->mode)->toBe('active')
        ->and($event->isRedelivery)->toBeFalse()
        ->and($event->destination)->toBe(WEBHOOK_DESTINATION)
        ->and($event->payload)->toBe($data);
});

it('reads a leave event', function () {
    $data = webhookEvent('leave', ['type' => 'group', 'groupId' => 'C1']);
    $event = LineLeaveEvent::fromArray($data, WEBHOOK_DESTINATION);

    expect($event->source)->toEqual(new Source('group', groupId: 'C1'))
        ->and($event->timestamp)->toBe(1462629479859)
        ->and($event->webhookEventId)->toBe('01FZ74A0TDDPYRVKNK77XKC3ZR')
        ->and($event->destination)->toBe(WEBHOOK_DESTINATION)
        ->and($event->payload)->toBe($data);
});

it('reads the catch-all event', function () {
    $event = LineWebhookReceived::fromArray(webhookFollowEvent(), WEBHOOK_DESTINATION);

    expect($event->type)->toBe('follow')
        ->and($event->source)->toEqual(new Source('user', 'U3d3edab4f36c6292e6d8a8131f141b8b'))
        ->and($event->replyToken)->toBe('85cbe770fa8b4f45bbe077b1d4be4a36')
        ->and($event->timestamp)->toBe(1705891467176)
        ->and($event->destination)->toBe(WEBHOOK_DESTINATION)
        ->and($event->payload)->toBe(webhookFollowEvent());
});

it('keeps types it does not know', function () {
    $data = ['type' => 'somethingNew', 'timestamp' => 1, 'unsend' => ['messageId' => '1']];
    $event = LineWebhookReceived::fromArray($data);

    expect($event->type)->toBe('somethingNew')
        ->and($event->source)->toBeNull()
        ->and($event->payload)->toBe($data);
});

it('gives typed events a source even when LINE sends none', function () {
    $event = LineFollowEvent::fromArray(['type' => 'follow']);

    expect($event->source)->toEqual(new Source(''))
        ->and($event->source->id())->toBeNull();
});

dataset('webhookEventClasses', [
    LineWebhookReceived::class,
    LineMessageReceived::class,
    LineFollowEvent::class,
    LineUnfollowEvent::class,
    LinePostbackEvent::class,
    LineJoinEvent::class,
    LineLeaveEvent::class,
]);

it('has no reply token in standby mode', function (string $class) {
    $data = webhookEvent('message');
    $data['mode'] = 'standby';

    $event = $class::fromArray($data);

    expect($event->mode)->toBe('standby');

    if (property_exists($event, 'replyToken')) {
        expect($event->replyToken)->toBeNull();
    }
})->with('webhookEventClasses');

it('defaults mode to active and timestamp to 0', function (string $class) {
    $event = $class::fromArray(['type' => 'message']);

    expect($event->mode)->toBe('active')
        ->and($event->timestamp)->toBe(0)
        ->and($event->webhookEventId)->toBeNull()
        ->and($event->isRedelivery)->toBeFalse()
        ->and($event->destination)->toBeNull()
        ->and($event->payload)->toBe(['type' => 'message']);
})->with('webhookEventClasses');

it('knows a redelivery', function (string $class) {
    $data = webhookEvent('message');
    $data['deliveryContext'] = ['isRedelivery' => true];

    expect($class::fromArray($data)->isRedelivery)->toBeTrue();
})->with('webhookEventClasses');

it('does not trust wrong types', function (string $class) {
    $data = [
        'type' => 'message',
        'mode' => ['x'],
        'timestamp' => 'soon',
        'webhookEventId' => 5.5,
        'replyToken' => ['t'],
        'source' => 'nope',
        'deliveryContext' => ['isRedelivery' => 'true'],
    ];

    $event = $class::fromArray($data);

    expect($event->mode)->toBe('active')
        ->and($event->timestamp)->toBe(0)
        ->and($event->webhookEventId)->toBeNull()
        ->and($event->isRedelivery)->toBeFalse();
})->with('webhookEventClasses');

it('has defaults in the constructor', function () {
    $event = new LineMessageReceived(source: new Source('user', 'U1'), text: 'hi');

    expect($event->messageType)->toBe('text')
        ->and($event->messageId)->toBe('')
        ->and($event->replyToken)->toBeNull()
        ->and($event->quoteToken)->toBeNull()
        ->and($event->timestamp)->toBe(0)
        ->and($event->mode)->toBe('active')
        ->and($event->payload)->toBe([])
        ->and($event->message)->toBe([]);
});

it('has missing markAsReadToken as null', function () {
    $data = webhookTextEvent();
    unset($data['message']['markAsReadToken']);

    expect(LineMessageReceived::fromArray($data)->markAsReadToken)->toBeNull();
});

it('survives serialization for queued listeners', function (object $event) {
    expect(unserialize(serialize($event)))->toEqual($event);
})->with([
    'catch-all' => fn () => LineWebhookReceived::fromArray(webhookTextEvent(), WEBHOOK_DESTINATION),
    'message' => fn () => LineMessageReceived::fromArray(webhookTextEvent(), WEBHOOK_DESTINATION),
    'follow' => fn () => LineFollowEvent::fromArray(webhookFollowEvent(), WEBHOOK_DESTINATION),
    'unfollow' => fn () => LineUnfollowEvent::fromArray(webhookEvent('unfollow'), WEBHOOK_DESTINATION),
    'postback' => fn () => LinePostbackEvent::fromArray(webhookPostbackEvent(), WEBHOOK_DESTINATION),
    'join' => fn () => LineJoinEvent::fromArray(webhookEvent('join', ['type' => 'group', 'groupId' => 'C1'], true)),
    'leave' => fn () => LineLeaveEvent::fromArray(webhookEvent('leave', ['type' => 'group', 'groupId' => 'C1'])),
]);
