<?php

declare(strict_types=1);

use Arga\LaravelLine\Contracts\MessagingManager;
use Arga\LaravelLine\Exceptions\InvalidConfigurationException;
use Arga\LaravelLine\Facades\LineMessaging;
use Arga\LaravelLine\Messages\TextMessage;
use Illuminate\Support\Facades\Http;

dataset('messaging invalid message lists', [
    'no messages' => [[]],
    'six messages' => [fn () => array_fill(0, 6, new TextMessage('Hi'))],
    'an int' => [[5]],
    'a string' => [['Hello']],
    'an empty array' => [[[]]],
    'an array without type' => [[['text' => 'Hi']]],
    'an empty type' => [[['type' => '', 'text' => 'Hi']]],
    'a non-string type' => [[['type' => 5]]],
    'one bad among good' => [fn () => [new TextMessage('Hi'), ['text' => 'no type']]],
]);

dataset('messaging invalid recipient lists', [
    'empty' => [[]],
    '501 IDs' => [fn () => array_map(static fn (int $i): string => 'U'.$i, range(1, 501))],
    'an empty string' => [['U1', '']],
    'a blank string' => [['U1', '  ']],
    'an int' => [['U1', 5]],
    'null' => [['U1', null]],
]);

dataset('messaging blank strings', ['empty' => [''], 'spaces' => ['   '], 'whitespace' => ["\t\n"]]);

it('rejects bad messages in every send method', function (array $messages) {
    Http::fake();

    $calls = [
        fn () => LineMessaging::reply('token', $messages),
        fn () => LineMessaging::push('U1', $messages),
        fn () => LineMessaging::multicast(['U1'], $messages),
        fn () => LineMessaging::broadcast($messages),
    ];

    foreach ($calls as $call) {
        expect($call)->toThrow(InvalidArgumentException::class);
    }

    Http::assertNothingSent();
})->with('messaging invalid message lists');

it('accepts exactly five messages', function () {
    Http::fake(['api.line.me/*' => Http::response([])]);

    LineMessaging::broadcast(array_fill(0, 5, new TextMessage('Hi')));

    Http::assertSentCount(1);
});

it('rejects bad multicast recipients', function (array $to) {
    Http::fake();

    expect(fn () => LineMessaging::multicast($to, [new TextMessage('Hi')]))->toThrow(InvalidArgumentException::class);

    Http::assertNothingSent();
})->with('messaging invalid recipient lists');

it('rejects a bad loading time', function (int $seconds) {
    Http::fake();

    expect(fn () => LineMessaging::showLoadingAnimation('U1', $seconds))->toThrow(InvalidArgumentException::class);

    Http::assertNothingSent();
})->with([0, 3, 4, 7, 61, 65, -5]);

it('accepts a good loading time', function (int $seconds) {
    Http::fake(['api.line.me/*' => Http::response([], 202)]);

    LineMessaging::showLoadingAnimation('U1', $seconds);

    Http::assertSentCount(1);
})->with([5, 25, 60]);

it('rejects a blank reply token, recipient, chat ID and mark-as-read token', function (string $blank) {
    Http::fake();

    $calls = [
        fn () => LineMessaging::reply($blank, [new TextMessage('Hi')]),
        fn () => LineMessaging::push($blank, [new TextMessage('Hi')]),
        fn () => LineMessaging::showLoadingAnimation($blank),
        fn () => LineMessaging::markAsRead($blank),
    ];

    foreach ($calls as $call) {
        expect($call)->toThrow(InvalidArgumentException::class);
    }

    Http::assertNothingSent();
})->with('messaging blank strings');

describe('without a channel access token', function () {
    beforeEach(function () {
        Http::fake();
    });

    it('throws when the token is missing or empty', function (?string $token) {
        config()->set('laravel-line.messaging.channel_access_token', $token);
        app()->forgetInstance(MessagingManager::class);
        LineMessaging::clearResolvedInstance(MessagingManager::class);

        expect(fn () => LineMessaging::push('U1', [new TextMessage('Hi')]))
            ->toThrow(InvalidConfigurationException::class, 'LINE_CHANNEL_ACCESS_TOKEN');

        Http::assertNothingSent();
    })->with([null, '', '   ']);

    it('throws for every request method', function () {
        config()->set('laravel-line.messaging.channel_access_token', null);
        app()->forgetInstance(MessagingManager::class);
        LineMessaging::clearResolvedInstance(MessagingManager::class);

        $calls = [
            fn () => LineMessaging::reply('token', [new TextMessage('Hi')]),
            fn () => LineMessaging::multicast(['U1'], [new TextMessage('Hi')]),
            fn () => LineMessaging::broadcast([new TextMessage('Hi')]),
            fn () => LineMessaging::showLoadingAnimation('U1'),
            fn () => LineMessaging::markAsRead('token'),
            fn () => LineMessaging::getQuota(),
            fn () => LineMessaging::getQuotaConsumption(),
        ];

        foreach ($calls as $call) {
            expect($call)->toThrow(InvalidConfigurationException::class, 'LINE_CHANNEL_ACCESS_TOKEN');
        }

        Http::assertNothingSent();
    });
});
