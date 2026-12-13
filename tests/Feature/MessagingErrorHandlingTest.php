<?php

declare(strict_types=1);

use Arga\LaravelLine\Exceptions\LineApiException;
use Arga\LaravelLine\Exceptions\LineException;
use Arga\LaravelLine\Facades\LineMessaging;
use Arga\LaravelLine\Messages\TextMessage;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

function messagingErrorCaught(Closure $call): LineApiException
{
    try {
        $call();
    } catch (LineApiException $e) {
        return $e;
    }

    throw new RuntimeException('No LineApiException was thrown.');
}

it('reads the details of a 400 error', function () {
    Http::fake(['api.line.me/*' => Http::response([
        'message' => 'The request body has 2 error(s)',
        'details' => [
            ['message' => 'Must be between 5 and 60', 'property' => 'loadingSeconds'],
            ['message' => 'must be a multiple of five', 'property' => 'loadingSeconds'],
        ],
    ], 400)]);

    $e = messagingErrorCaught(fn () => LineMessaging::showLoadingAnimation('U1'));

    expect($e)->toBeInstanceOf(LineException::class)
        ->and($e->status)->toBe(400)
        ->and($e->getCode())->toBe(400)
        ->and($e->errorDescription)->toBe('The request body has 2 error(s)')
        ->and($e->error)->toBeNull()
        ->and($e->response)->toBeInstanceOf(Response::class)
        ->and($e->details)->toBe([
            ['message' => 'Must be between 5 and 60', 'property' => 'loadingSeconds'],
            ['message' => 'must be a multiple of five', 'property' => 'loadingSeconds'],
        ])
        ->and($e->getMessage())->toContain(
            'HTTP status 400',
            'The request body has 2 error(s)',
            'Details: loadingSeconds: Must be between 5 and 60; loadingSeconds: must be a multiple of five',
        );
});

it('has no details for a 400 error without them', function () {
    Http::fake(['api.line.me/*' => Http::response([
        'message' => 'Invalid markAsReadToken. Tokens must be used by the bot that received them via Webhook.',
    ], 400)]);

    $e = messagingErrorCaught(fn () => LineMessaging::markAsRead('wrong-bot-token'));

    expect($e->status)->toBe(400)
        ->and($e->details)->toBe([])
        ->and($e->errorDescription)->toBe('Invalid markAsReadToken. Tokens must be used by the bot that received them via Webhook.')
        ->and($e->getMessage())->not->toContain('Details:');
});

it('reports a rate limit', function () {
    Http::fake(['api.line.me/*' => Http::response(['message' => 'The API rate limit has been exceeded. Try again later.'], 429)]);

    $e = messagingErrorCaught(fn () => LineMessaging::push('U1', [new TextMessage('Hi')]));

    expect($e->status)->toBe(429)
        ->and($e->errorDescription)->toBe('The API rate limit has been exceeded. Try again later.');
});

it('reports a bad channel access token', function () {
    Http::fake(['api.line.me/*' => Http::response(['message' => 'Authentication failed due to the following reason: invalid token.'], 401)]);

    $e = messagingErrorCaught(fn () => LineMessaging::getQuota());

    expect($e->status)->toBe(401)
        ->and($e->errorDescription)->toBe('Authentication failed due to the following reason: invalid token.');
});

it('skips malformed detail entries', function () {
    Http::fake(['api.line.me/*' => Http::response([
        'message' => 'The request body has errors',
        'details' => [
            'not an array',
            ['property' => 'messages[0]'],
            ['message' => '', 'property' => 'messages[1]'],
            ['message' => 'may not be empty', 'property' => 'messages[2].text'],
            ['message' => 'No property given'],
            ['message' => 5, 'property' => 'messages[3]'],
        ],
    ], 400)]);

    $e = messagingErrorCaught(fn () => LineMessaging::broadcast([new TextMessage('Hi')]));

    expect($e->details)->toBe([
        ['message' => 'may not be empty', 'property' => 'messages[2].text'],
        ['message' => 'No property given', 'property' => null],
    ])->and($e->getMessage())->toContain('Details: messages[2].text: may not be empty; No property given.');
});

it('ignores details that are not a list', function () {
    Http::fake(['api.line.me/*' => Http::response(['message' => 'Bad', 'details' => 'oops'], 400)]);

    expect(messagingErrorCaught(fn () => LineMessaging::getQuotaConsumption())->details)->toBe([]);
});

it('throws for a 200 response that is not JSON', function () {
    Http::fake(['api.line.me/*' => Http::response('OK', 200, ['Content-Type' => 'text/plain'])]);

    $e = messagingErrorCaught(fn () => LineMessaging::getQuota());

    expect($e->status)->toBe(200)
        ->and($e->getMessage())->toContain('unexpected response');
});

it('throws for a 200 response with the wrong shape', function (string $method, array $body) {
    Http::fake(['api.line.me/*' => Http::response($body)]);

    $e = messagingErrorCaught(fn () => LineMessaging::{$method}());

    expect($e->status)->toBe(200)
        ->and($e->getMessage())->toContain('unexpected response')
        ->and($e->getPrevious())->toBeInstanceOf(InvalidArgumentException::class);
})->with([
    'quota with an unknown type' => ['getQuota', ['type' => 'unlimited']],
    'quota without a type' => ['getQuota', []],
    'consumption without usage' => ['getQuotaConsumption', []],
]);

it('throws for a send response with malformed sent messages', function () {
    Http::fake(['api.line.me/*' => Http::response(['sentMessages' => [['quoteToken' => 'q']]])]);

    $e = messagingErrorCaught(fn () => LineMessaging::push('U1', [new TextMessage('Hi')]));

    expect($e->getMessage())->toContain('unexpected response');
});

it('throws for a 500 HTML response', function () {
    Http::fake(['api.line.me/*' => Http::response('<html><body>Internal Server Error</body></html>', 500, ['Content-Type' => 'text/html'])]);

    $e = messagingErrorCaught(fn () => LineMessaging::reply('token', [new TextMessage('Hi')]));

    expect($e->status)->toBe(500)
        ->and($e->error)->toBeNull()
        ->and($e->errorDescription)->toBeNull()
        ->and($e->details)->toBe([])
        ->and($e->getMessage())->toBe('LINE API request failed with HTTP status 500.');
});
