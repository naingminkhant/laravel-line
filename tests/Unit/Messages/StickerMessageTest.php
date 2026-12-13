<?php

declare(strict_types=1);

use Arga\LaravelLine\Messages\Message;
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
