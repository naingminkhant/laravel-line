<?php

declare(strict_types=1);

use Arga\LaravelLine\Messages\Message;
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
