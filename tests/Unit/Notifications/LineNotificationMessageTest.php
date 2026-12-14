<?php

declare(strict_types=1);

use Arga\LaravelLine\Messages\StickerMessage;
use Arga\LaravelLine\Messages\TextMessage;
use Arga\LaravelLine\Notifications\LineNotificationMessage;

it('starts empty with default settings', function () {
    $message = new LineNotificationMessage;

    expect($message->messages)->toBe([])
        ->and($message->to)->toBeNull()
        ->and($message->notificationDisabled)->toBeFalse()
        ->and($message->withRetryKey)->toBeFalse()
        ->and($message->retryKey)->toBeNull();
});

it('takes messages in make() and the constructor', function () {
    $text = TextMessage::make('a');
    $raw = ['type' => 'text', 'text' => 'b'];

    expect(LineNotificationMessage::make($text, $raw)->messages)->toBe([$text, $raw])
        ->and((new LineNotificationMessage($text))->messages)->toBe([$text]);
});

it('turns a string into a text message', function () {
    $message = LineNotificationMessage::make('Hello');

    expect($message->messages)->toHaveCount(1)
        ->and($message->messages[0])->toBeInstanceOf(TextMessage::class)
        ->and($message->messages[0]->toArray())->toBe(['type' => 'text', 'text' => 'Hello']);
});

it('rejects an empty string', function () {
    LineNotificationMessage::make('');
})->throws(InvalidArgumentException::class);

it('adds messages one by one and returns itself', function () {
    $message = new LineNotificationMessage;

    expect($message->message('a'))->toBe($message)
        ->and($message->message(StickerMessage::make('446', '1988')))->toBe($message)
        ->and($message->message(['type' => 'text', 'text' => 'c']))->toBe($message)
        ->and($message->messages)->toHaveCount(3);
});

it('flattens a list of messages', function () {
    $sticker = StickerMessage::make('446', '1988');
    $message = LineNotificationMessage::make()->message(['a', $sticker, ['type' => 'text', 'text' => 'c']]);

    expect($message->messages)->toHaveCount(3)
        ->and($message->messages[0])->toBeInstanceOf(TextMessage::class)
        ->and($message->messages[1])->toBe($sticker)
        ->and($message->messages[2])->toBe(['type' => 'text', 'text' => 'c']);
});

it('adds nothing for an empty list', function () {
    expect(LineNotificationMessage::make()->message([])->messages)->toBe([]);
});

it('rejects a list item of another type', function (mixed $item) {
    LineNotificationMessage::make()->message([$item]);
})->throws(InvalidArgumentException::class, 'must be a Message object')->with([
    'int' => [5],
    'null' => [null],
    'object' => [new stdClass],
    'bool' => [true],
]);

it('rejects a message array without a usable type', function (array $raw) {
    LineNotificationMessage::make($raw);
})->throws(InvalidArgumentException::class, 'needs a "type"')->with([
    'no type' => [['text' => 'x']],
    'empty type' => [['type' => '', 'text' => 'x']],
    'non-string type' => [['type' => 1]],
]);

it('rejects a message array with non-string keys', function () {
    LineNotificationMessage::make(['type' => 'text', 0 => 'x']);
})->throws(InvalidArgumentException::class, 'keys of a LINE message array must be strings');

it('sets the recipient', function () {
    $message = new LineNotificationMessage;

    expect($message->to('U1')->to)->toBe('U1')
        ->and($message->to(['U1', 'U2'])->to)->toBe(['U1', 'U2'])
        ->and($message->to('U1'))->toBe($message);
});

it('sets notificationDisabled', function () {
    $message = new LineNotificationMessage;

    expect($message->notificationDisabled()->notificationDisabled)->toBeTrue()
        ->and($message->notificationDisabled(false)->notificationDisabled)->toBeFalse();
});

it('asks for a retry key with or without a given key', function () {
    $message = new LineNotificationMessage;

    expect($message->retryKey())->toBe($message)
        ->and($message->withRetryKey)->toBeTrue()
        ->and($message->retryKey)->toBeNull();

    $message->retryKey('123e4567-e89b-42d3-a456-426655440000');

    expect($message->withRetryKey)->toBeTrue()
        ->and($message->retryKey)->toBe('123e4567-e89b-42d3-a456-426655440000');

    $message->retryKey(null);

    expect($message->retryKey)->toBeNull()->and($message->withRetryKey)->toBeTrue();
});
