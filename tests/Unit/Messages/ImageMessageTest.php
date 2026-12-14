<?php

declare(strict_types=1);

use Arga\LaravelLine\Messages\Actions\MessageAction;
use Arga\LaravelLine\Messages\ImageMessage;
use Arga\LaravelLine\Messages\Message;
use Arga\LaravelLine\Messages\QuickReply;

it('implements Message', function () {
    expect(ImageMessage::make('https://example.com/a.jpg'))->toBeInstanceOf(Message::class);
});

it('uses the original image as the preview by default', function () {
    expect(ImageMessage::make('https://example.com/a.jpg')->toArray())->toBe([
        'type' => 'image',
        'originalContentUrl' => 'https://example.com/a.jpg',
        'previewImageUrl' => 'https://example.com/a.jpg',
    ]);
});

it('uses a separate preview when given', function () {
    $message = ImageMessage::make('https://example.com/a.jpg', 'https://example.com/small.jpg');

    expect($message->previewImageUrl)->toBe('https://example.com/small.jpg')
        ->and($message->toArray()['previewImageUrl'])->toBe('https://example.com/small.jpg');
});

it('accepts HTTPS in any case', function () {
    expect(ImageMessage::make('HTTPS://example.com/a.jpg')->originalContentUrl)->toBe('HTTPS://example.com/a.jpg');
});

it('accepts a URL of exactly 2000 characters', function () {
    $url = 'https://'.str_repeat('a', 1992);

    expect(strlen($url))->toBe(2000)
        ->and(ImageMessage::make($url)->originalContentUrl)->toBe($url);
});

it('rejects a bad original URL', function (string $url) {
    ImageMessage::make($url);
})->throws(InvalidArgumentException::class)->with([
    'http' => ['http://example.com/a.jpg'],
    'no scheme' => ['example.com/a.jpg'],
    'empty' => [''],
    'only the scheme' => ['https://'],
    'too long' => ['https://'.str_repeat('a', 1993)],
]);

it('rejects a bad preview URL', function (string $url) {
    ImageMessage::make('https://example.com/a.jpg', $url);
})->throws(InvalidArgumentException::class)->with([
    'http' => ['http://example.com/small.jpg'],
    'empty' => [''],
    'only the scheme' => ['https://'],
    'too long' => ['https://'.str_repeat('a', 1993)],
]);

it('adds a quick reply without changing the original', function () {
    $original = ImageMessage::make('https://example.com/a.jpg');
    $quickReply = QuickReply::make()->addAction(MessageAction::make('Yes'));
    $withReply = $original->quickReply($quickReply);

    expect($withReply)->not->toBe($original)
        ->and($original->quickReply)->toBeNull()
        ->and($original->toArray())->not->toHaveKey('quickReply')
        ->and($withReply->toArray()['quickReply'])->toBe($quickReply->toArray())
        ->and($withReply->quickReply(null)->toArray())->not->toHaveKey('quickReply');
});

it('keeps the preview when adding a quick reply', function () {
    $message = ImageMessage::make('https://example.com/a.jpg', 'https://example.com/small.jpg')
        ->quickReply(QuickReply::make()->addAction(MessageAction::make('Yes')));

    expect($message->previewImageUrl)->toBe('https://example.com/small.jpg');
});

it('rejects an empty quick reply', function () {
    ImageMessage::make('https://example.com/a.jpg')->quickReply(QuickReply::make());
})->throws(InvalidArgumentException::class, 'A quick reply needs at least one button');
