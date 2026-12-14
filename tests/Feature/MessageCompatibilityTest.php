<?php

declare(strict_types=1);

use Arga\LaravelLine\Facades\LineMessaging;
use Arga\LaravelLine\Messages\Actions\PostbackAction;
use Arga\LaravelLine\Messages\FlexMessage;
use Arga\LaravelLine\Messages\ImageMessage;
use Arga\LaravelLine\Messages\QuickReply;
use Arga\LaravelLine\Messages\StickerMessage;
use Arga\LaravelLine\Messages\TextMessage;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

function compatFake(): void
{
    Http::fake(['api.line.me/*' => Http::response(['sentMessages' => []], 200, ['x-line-request-id' => 'req-1'])]);
}

function compatAssertBody(array $body): void
{
    Http::assertSentCount(1);
    Http::assertSent(fn (Request $request): bool => $request->data() === $body);
}

it('pushes a mix of raw arrays, 2.x constructors and new builders', function () {
    compatFake();

    LineMessaging::push('U1', [
        ['type' => 'text', 'text' => 'raw'],
        new TextMessage('hi', quoteToken: 'q'),
        new StickerMessage('446', '1988', 'q'),
        TextMessage::make('built')->quickReply(QuickReply::make()->addAction(PostbackAction::make('Buy', 'a=1')->displayText('Bought'))),
        ImageMessage::make('https://example.com/a.jpg'),
    ]);

    compatAssertBody([
        'to' => 'U1',
        'messages' => [
            ['type' => 'text', 'text' => 'raw'],
            ['type' => 'text', 'text' => 'hi', 'quoteToken' => 'q'],
            ['type' => 'sticker', 'packageId' => '446', 'stickerId' => '1988', 'quoteToken' => 'q'],
            ['type' => 'text', 'text' => 'built', 'quickReply' => ['items' => [[
                'type' => 'action',
                'action' => ['type' => 'postback', 'label' => 'Buy', 'data' => 'a=1', 'displayText' => 'Bought'],
            ]]]],
            ['type' => 'image', 'originalContentUrl' => 'https://example.com/a.jpg', 'previewImageUrl' => 'https://example.com/a.jpg'],
        ],
    ]);
});

it('replies with a mix of raw arrays, 2.x constructors and new builders', function () {
    compatFake();

    LineMessaging::reply('token', [
        ['type' => 'sticker', 'packageId' => '446', 'stickerId' => '1988'],
        new TextMessage('hi', 'q'),
        FlexMessage::make('Alt', '{"type":"bubble","body":{"type":"box","layout":"vertical","contents":[]}}'),
    ]);

    compatAssertBody([
        'replyToken' => 'token',
        'messages' => [
            ['type' => 'sticker', 'packageId' => '446', 'stickerId' => '1988'],
            ['type' => 'text', 'text' => 'hi', 'quoteToken' => 'q'],
            ['type' => 'flex', 'altText' => 'Alt', 'contents' => [
                'type' => 'bubble',
                'body' => ['type' => 'box', 'layout' => 'vertical', 'contents' => []],
            ]],
        ],
    ]);
});

it('sends raw arrays exactly as given', function () {
    compatFake();
    $raw = ['type' => 'imagemap', 'baseUrl' => 'https://example.com/m', 'altText' => 'x', 'extra' => ['a' => 1]];

    LineMessaging::push('U1', [$raw]);

    compatAssertBody(['to' => 'U1', 'messages' => [$raw]]);
});

it('sends a text message with only the 2.x fields exactly as before', function () {
    compatFake();

    LineMessaging::push('U1', [new TextMessage('hi')]);

    compatAssertBody(['to' => 'U1', 'messages' => [['type' => 'text', 'text' => 'hi']]]);
});

it('still rejects a raw array without a type', function () {
    compatFake();

    LineMessaging::push('U1', [['text' => 'no type']]);
})->throws(InvalidArgumentException::class);
