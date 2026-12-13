<?php

declare(strict_types=1);

use Arga\LaravelLine\Exceptions\LineApiException;
use Arga\LaravelLine\Facades\LineMessaging;
use Arga\LaravelLine\Messages\TextMessage;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

const MESSAGING_RETRY_KEY = '123e4567-e89b-42d3-a456-426655440000';

function messagingRetryAcceptedHeaders(): array
{
    return [
        'x-line-request-id' => '123e4567-e89b-12d3-a456-426655440002',
        'x-line-accepted-request-id' => '123e4567-e89b-12d3-a456-426655440001',
    ];
}

function messagingRetryAcceptedBody(): array
{
    return [
        'message' => 'The retry key is already accepted',
        'sentMessages' => [['id' => '461230966842064897', 'quoteToken' => 'IStG5h1Tz7b...']],
    ];
}

function messagingRetryCaught(Closure $call): Throwable
{
    try {
        $call();
    } catch (Throwable $e) {
        return $e;
    }

    throw new RuntimeException('Nothing was thrown.');
}

it('treats a 409 with an accepted request ID as success', function () {
    Http::fake(['api.line.me/*' => Http::response(messagingRetryAcceptedBody(), 409, messagingRetryAcceptedHeaders())]);

    $result = LineMessaging::push('U1', [new TextMessage('Hello')], MESSAGING_RETRY_KEY);

    expect($result->wasAlreadyAccepted())->toBeTrue()
        ->and($result->acceptedRequestId)->toBe('123e4567-e89b-12d3-a456-426655440001')
        ->and($result->requestId)->toBe('123e4567-e89b-12d3-a456-426655440002')
        ->and($result->sentMessages)->toHaveCount(1)
        ->and($result->sentMessages[0]->id)->toBe('461230966842064897')
        ->and($result->sentMessages[0]->quoteToken)->toBe('IStG5h1Tz7b...');
});

it('gives no sent messages for a broadcast 409 that has only a message', function () {
    Http::fake(['api.line.me/*' => Http::response(
        ['message' => 'The retry key is already accepted'],
        409,
        messagingRetryAcceptedHeaders(),
    )]);

    $result = LineMessaging::broadcast([new TextMessage('Hello')], MESSAGING_RETRY_KEY);

    expect($result->wasAlreadyAccepted())->toBeTrue()
        ->and($result->sentMessages)->toBe([]);
});

it('treats a multicast 409 as success too', function () {
    Http::fake(['api.line.me/*' => Http::response(
        ['message' => 'The retry key is already accepted'],
        409,
        messagingRetryAcceptedHeaders(),
    )]);

    expect(LineMessaging::multicast(['U1'], [new TextMessage('Hello')], MESSAGING_RETRY_KEY)->wasAlreadyAccepted())->toBeTrue();
});

it('throws for a 409 without the accepted request ID header', function () {
    Http::fake(['api.line.me/*' => Http::response(
        ['message' => 'The retry key is already accepted'],
        409,
        ['x-line-request-id' => '123e4567-e89b-12d3-a456-426655440002'],
    )]);

    $e = messagingRetryCaught(fn () => LineMessaging::push('U1', [new TextMessage('Hello')], MESSAGING_RETRY_KEY));

    expect($e)->toBeInstanceOf(LineApiException::class)
        ->and($e->status)->toBe(409)
        ->and($e->errorDescription)->toBe('The retry key is already accepted');
});

it('does not use the accepted request ID of a successful response', function () {
    Http::fake(['api.line.me/*' => Http::response(['sentMessages' => []], 200, messagingRetryAcceptedHeaders())]);

    expect(LineMessaging::push('U1', [new TextMessage('Hello')], MESSAGING_RETRY_KEY)->wasAlreadyAccepted())->toBeFalse();
});

it('sends the same key twice and gets 200 and then 409', function () {
    Http::fake(['api.line.me/*' => Http::sequence()
        ->push(
            ['sentMessages' => [['id' => '461230966842064897', 'quoteToken' => 'IStG5h1Tz7b...']]],
            200,
            ['x-line-request-id' => '123e4567-e89b-12d3-a456-426655440001'],
        )
        ->push(messagingRetryAcceptedBody(), 409, messagingRetryAcceptedHeaders())]);

    $first = LineMessaging::push('U1', [new TextMessage('Hello')], MESSAGING_RETRY_KEY);
    $second = LineMessaging::push('U1', [new TextMessage('Hello')], MESSAGING_RETRY_KEY);

    expect($first->wasAlreadyAccepted())->toBeFalse()
        ->and($second->wasAlreadyAccepted())->toBeTrue()
        ->and($second->acceptedRequestId)->toBe($first->requestId)
        ->and($second->sentMessages[0]->id)->toBe($first->sentMessages[0]->id);

    Http::assertSentCount(2);
    Http::assertSent(static fn (Request $request): bool => $request->header('X-Line-Retry-Key') === [MESSAGING_RETRY_KEY]);
});

it('rejects a retry key that is not a UUID', function (string $key) {
    Http::fake();

    expect(fn () => LineMessaging::push('U1', [new TextMessage('Hello')], $key))
        ->toThrow(InvalidArgumentException::class, 'retry key');

    Http::assertNothingSent();
})->with(['short string' => 'abc', 'empty' => '', 'uuid with a typo' => '123e4567-e89b-42d3-a456-42665544000g', 'no dashes' => '123e4567e89b42d3a456426655440000x']);

it('rejects a bad retry key for multicast and broadcast', function () {
    Http::fake();

    expect(fn () => LineMessaging::multicast(['U1'], [new TextMessage('Hello')], 'abc'))->toThrow(InvalidArgumentException::class)
        ->and(fn () => LineMessaging::broadcast([new TextMessage('Hello')], 'abc'))->toThrow(InvalidArgumentException::class);

    Http::assertNothingSent();
});
