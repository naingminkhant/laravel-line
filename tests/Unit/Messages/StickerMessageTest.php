<?php

declare(strict_types=1);

use Arga\LaravelLine\Messages\Actions\MessageAction;
use Arga\LaravelLine\Messages\Message;
use Arga\LaravelLine\Messages\QuickReply;
use Arga\LaravelLine\Messages\StickerMessage;

it('implements Message', function () {
    expect(new StickerMessage('446', '1988'))->toBeInstanceOf(Message::class);
});

it('turns into a LINE sticker message', function () {
    expect((new StickerMessage('446', '1988'))->toArray())
        ->toBe(['type' => 'sticker', 'packageId' => '446', 'stickerId' => '1988']);
});

it('adds the quote token when given', function () {
    expect((new StickerMessage('446', '1988', 'IStG5h1Tz7b'))->toArray())
        ->toBe(['type' => 'sticker', 'packageId' => '446', 'stickerId' => '1988', 'quoteToken' => 'IStG5h1Tz7b']);
});

it('leaves out a null or empty quote token', function (?string $quoteToken) {
    expect((new StickerMessage('446', '1988', $quoteToken))->toArray())->not->toHaveKey('quoteToken');
})->with([null, '']);

it('rejects an empty package or sticker ID', function (string $packageId, string $stickerId) {
    new StickerMessage($packageId, $stickerId);
})->throws(InvalidArgumentException::class)->with([
    'empty package' => ['', '1988'],
    'empty sticker' => ['446', ''],
    'blank package' => ['  ', '1988'],
    'blank sticker' => ['446', ' '],
    'both empty' => ['', ''],
]);

it('builds a message with make()', function () {
    expect(StickerMessage::make('446', '1988')->toArray())
        ->toBe(['type' => 'sticker', 'packageId' => '446', 'stickerId' => '1988']);
});

it('rejects empty IDs in make()', function () {
    StickerMessage::make('', '1988');
})->throws(InvalidArgumentException::class);

it('still accepts the 2.x positional constructor', function () {
    $message = new StickerMessage('446', '1988', 'q');

    expect($message->quoteToken)->toBe('q')
        ->and($message->quickReply)->toBeNull()
        ->and($message->toArray())->toBe([
            'type' => 'sticker', 'packageId' => '446', 'stickerId' => '1988', 'quoteToken' => 'q',
        ]);
});

it('returns a new message from quoteToken() and leaves the original alone', function () {
    $original = StickerMessage::make('446', '1988');
    $quoted = $original->quoteToken('q1');

    expect($quoted)->not->toBe($original)
        ->and($original->quoteToken)->toBeNull()
        ->and($quoted->toArray())->toHaveKey('quoteToken', 'q1')
        ->and($quoted->quoteToken('')->toArray())->not->toHaveKey('quoteToken')
        ->and($quoted->quoteToken(null)->toArray())->not->toHaveKey('quoteToken');
});

it('returns a new message from quickReply() and leaves the original alone', function () {
    $quickReply = QuickReply::make()->addAction(MessageAction::make('Yes'));
    $original = StickerMessage::make('446', '1988')->quoteToken('q1');
    $withReply = $original->quickReply($quickReply);

    expect($withReply)->not->toBe($original)
        ->and($original->quickReply)->toBeNull()
        ->and($original->toArray())->not->toHaveKey('quickReply')
        ->and($withReply->quoteToken)->toBe('q1')
        ->and($withReply->toArray()['quickReply'])->toBe($quickReply->toArray())
        ->and($withReply->quickReply(null)->toArray())->not->toHaveKey('quickReply');
});

it('rejects an empty quick reply', function () {
    StickerMessage::make('446', '1988')->quickReply(QuickReply::make());
})->throws(InvalidArgumentException::class, 'A quick reply needs at least one button');
