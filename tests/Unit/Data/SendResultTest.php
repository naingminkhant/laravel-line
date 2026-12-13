<?php

declare(strict_types=1);

use Arga\LaravelLine\Data\SendResult;
use Arga\LaravelLine\Data\SentMessage;

it('is created from LINE sample data', function () {
    $result = SendResult::fromArray(
        ['sentMessages' => [['id' => '461230966842064897', 'quoteToken' => 'IStG5h1Tz7b...']]],
        requestId: 'req-1',
    );

    expect($result->sentMessages)->toHaveCount(1)
        ->and($result->sentMessages[0])->toBeInstanceOf(SentMessage::class)
        ->and($result->sentMessages[0]->id)->toBe('461230966842064897')
        ->and($result->sentMessages[0]->quoteToken)->toBe('IStG5h1Tz7b...')
        ->and($result->requestId)->toBe('req-1')
        ->and($result->acceptedRequestId)->toBeNull();
});

it('has no sent messages for an empty body', function () {
    expect(SendResult::fromArray([])->sentMessages)->toBe([]);
});

it('ignores other keys such as the 409 message', function () {
    $result = SendResult::fromArray(['message' => 'The retry key is already accepted']);

    expect($result->sentMessages)->toBe([]);
});

it('keeps the order of several sent messages', function () {
    $result = SendResult::fromArray(['sentMessages' => [['id' => '1'], ['id' => 2], ['id' => '3']]]);

    expect(array_map(static fn (SentMessage $m): string => $m->id, $result->sentMessages))->toBe(['1', '2', '3']);
});

it('knows when the request was already accepted', function () {
    expect(SendResult::fromArray([], acceptedRequestId: 'accepted-1')->wasAlreadyAccepted())->toBeTrue()
        ->and(SendResult::fromArray([], requestId: 'req-1')->wasAlreadyAccepted())->toBeFalse()
        ->and(new SendResult)->wasAlreadyAccepted()->toBeFalse();
});

it('turns into an array', function () {
    $result = SendResult::fromArray(
        ['sentMessages' => [['id' => '1', 'quoteToken' => 'q'], ['id' => '2']]],
        requestId: 'req-1',
        acceptedRequestId: 'accepted-1',
    );

    expect($result->toArray())->toBe([
        'sentMessages' => [['id' => '1', 'quoteToken' => 'q'], ['id' => '2']],
        'requestId' => 'req-1',
        'acceptedRequestId' => 'accepted-1',
    ]);
});

it('turns an empty result into an array', function () {
    expect((new SendResult)->toArray())->toBe(['sentMessages' => [], 'requestId' => null, 'acceptedRequestId' => null]);
});

it('rejects sentMessages that are malformed', function (array $data) {
    SendResult::fromArray($data);
})->throws(InvalidArgumentException::class)->with([
    'not a list' => [['sentMessages' => 'nope']],
    'entry is a string' => [['sentMessages' => ['nope']]],
    'entry without id' => [['sentMessages' => [['quoteToken' => 'q']]]],
]);
