<?php

declare(strict_types=1);

use Arga\LaravelLine\Messages\Actions\MessageAction;
use Arga\LaravelLine\Messages\Message;
use Arga\LaravelLine\Messages\QuickReply;
use Arga\LaravelLine\Messages\TextMessage;

it('implements Message', function () {
    expect(new TextMessage('Hello'))->toBeInstanceOf(Message::class);
});

it('turns into a LINE text message', function () {
    expect((new TextMessage('Hello'))->toArray())->toBe(['type' => 'text', 'text' => 'Hello']);
});

it('adds the quote token when given', function () {
    expect((new TextMessage('Hello', 'IStG5h1Tz7b'))->toArray())
        ->toBe(['type' => 'text', 'text' => 'Hello', 'quoteToken' => 'IStG5h1Tz7b']);
});

it('leaves out a null or empty quote token', function (?string $quoteToken) {
    expect((new TextMessage('Hello', $quoteToken))->toArray())->not->toHaveKey('quoteToken');
})->with([null, '']);

it('keeps the text as it is', function () {
    expect((new TextMessage(' hi there '))->toArray()['text'])->toBe(' hi there ');
});

it('rejects empty text', function () {
    new TextMessage('');
})->throws(InvalidArgumentException::class);

it('builds a message with make()', function () {
    expect(TextMessage::make('Hello')->toArray())->toBe(['type' => 'text', 'text' => 'Hello']);
});

it('rejects empty text in make()', function () {
    TextMessage::make('');
})->throws(InvalidArgumentException::class);

it('still accepts the 2.x constructor arguments', function () {
    $message = new TextMessage('hi', quoteToken: 'q');

    expect($message->text)->toBe('hi')
        ->and($message->quoteToken)->toBe('q')
        ->and($message->quickReply)->toBeNull()
        ->and($message->toArray())->toBe(['type' => 'text', 'text' => 'hi', 'quoteToken' => 'q']);
});

it('returns a new message from quoteToken() and leaves the original alone', function () {
    $original = TextMessage::make('Hello');
    $quoted = $original->quoteToken('q1');

    expect($quoted)->not->toBe($original)
        ->and($original->quoteToken)->toBeNull()
        ->and($quoted->toArray())->toHaveKey('quoteToken', 'q1')
        ->and($quoted->quoteToken(null)->toArray())->not->toHaveKey('quoteToken')
        ->and($quoted->quoteToken('')->toArray())->not->toHaveKey('quoteToken');
});

it('returns a new message from quickReply() and leaves the original alone', function () {
    $quickReply = QuickReply::make()->addAction(MessageAction::make('Yes'));
    $original = TextMessage::make('Hello')->quoteToken('q1');
    $withReply = $original->quickReply($quickReply);

    expect($withReply)->not->toBe($original)
        ->and($original->quickReply)->toBeNull()
        ->and($original->toArray())->not->toHaveKey('quickReply')
        ->and($withReply->quoteToken)->toBe('q1')
        ->and($withReply->toArray()['quickReply'])->toBe([
            'items' => [['type' => 'action', 'action' => ['type' => 'message', 'label' => 'Yes', 'text' => 'Yes']]],
        ])
        ->and($withReply->quickReply(null)->toArray())->not->toHaveKey('quickReply');
});

it('rejects an empty quick reply', function () {
    TextMessage::make('Hello')->quickReply(QuickReply::make());
})->throws(InvalidArgumentException::class, 'A quick reply needs at least one button');

it('rejects an empty quick reply in the constructor', function () {
    new TextMessage('Hello', null, QuickReply::make());
})->throws(InvalidArgumentException::class, 'A quick reply needs at least one button');
