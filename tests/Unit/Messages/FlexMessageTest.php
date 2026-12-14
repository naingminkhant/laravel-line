<?php

declare(strict_types=1);

use Arga\LaravelLine\Messages\Actions\MessageAction;
use Arga\LaravelLine\Messages\FlexMessage;
use Arga\LaravelLine\Messages\Message;
use Arga\LaravelLine\Messages\QuickReply;

function builderBubble(): array
{
    return ['type' => 'bubble', 'body' => ['type' => 'box', 'layout' => 'vertical', 'contents' => [
        ['type' => 'text', 'text' => 'Hello'],
    ]]];
}

it('implements Message', function () {
    expect(FlexMessage::make('Alt', builderBubble()))->toBeInstanceOf(Message::class);
});

it('builds from a bubble array', function () {
    expect(FlexMessage::make('Alt', builderBubble())->toArray())->toBe([
        'type' => 'flex',
        'altText' => 'Alt',
        'contents' => builderBubble(),
    ]);
});

it('builds from a carousel array', function () {
    $carousel = ['type' => 'carousel', 'contents' => [builderBubble(), builderBubble()]];

    expect(FlexMessage::make('Alt', $carousel)->toArray()['contents'])->toBe($carousel);
});

it('builds from a JSON string', function () {
    $message = FlexMessage::make('Alt', json_encode(builderBubble(), JSON_THROW_ON_ERROR));

    expect($message->contents)->toBe(builderBubble());
});

it('builds from a JSON carousel string', function () {
    $carousel = ['type' => 'carousel', 'contents' => [builderBubble()]];

    expect(FlexMessage::make('Alt', json_encode($carousel, JSON_THROW_ON_ERROR))->contents)->toBe($carousel);
});

it('rejects JSON that is not valid', function () {
    FlexMessage::make('Alt', '{"type": "bubble"');
})->throws(InvalidArgumentException::class, 'not valid JSON');

it('rejects JSON that is not an object', function (string $json) {
    FlexMessage::make('Alt', $json);
})->throws(InvalidArgumentException::class, 'must be a JSON object')->with([
    'number' => ['5'],
    'string' => ['"bubble"'],
    'null' => ['null'],
    'true' => ['true'],
]);

it('rejects contents without a bubble or carousel type', function (array $contents) {
    FlexMessage::make('Alt', $contents);
})->throws(InvalidArgumentException::class, 'must be a "bubble" or a "carousel"')->with([
    'no type' => [['body' => []]],
    'other type' => [['type' => 'box']],
    'empty' => [[]],
    'non-string type' => [['type' => 5]],
]);

it('hints at passing only the contents when given a whole flex message', function () {
    FlexMessage::make('Alt', ['type' => 'flex', 'altText' => 'Alt', 'contents' => builderBubble()]);
})->throws(InvalidArgumentException::class, 'Pass only the "contents" part');

it('accepts alt text of 1 and 1500 characters', function (string $altText) {
    expect(FlexMessage::make($altText, builderBubble())->altText)->toBe($altText);
})->with([
    'one' => ['a'],
    'max' => [str_repeat('a', 1500)],
    'max multibyte' => [str_repeat('あ', 1500)],
]);

it('rejects bad alt text', function (string $altText) {
    FlexMessage::make($altText, builderBubble());
})->throws(InvalidArgumentException::class, '1 to 1500 characters')->with([
    'empty' => [''],
    'whitespace' => ["  \n "],
    'too long' => [str_repeat('a', 1501)],
    'too long multibyte' => [str_repeat('あ', 1501)],
]);

it('adds a quick reply without changing the original', function () {
    $original = FlexMessage::make('Alt', builderBubble());
    $quickReply = QuickReply::make()->addAction(MessageAction::make('Yes'));
    $withReply = $original->quickReply($quickReply);

    expect($withReply)->not->toBe($original)
        ->and($original->quickReply)->toBeNull()
        ->and($original->toArray())->not->toHaveKey('quickReply')
        ->and($withReply->toArray()['quickReply'])->toBe($quickReply->toArray())
        ->and($withReply->quickReply(null)->toArray())->not->toHaveKey('quickReply');
});

it('rejects an empty quick reply', function () {
    FlexMessage::make('Alt', builderBubble())->quickReply(QuickReply::make());
})->throws(InvalidArgumentException::class, 'A quick reply needs at least one button');
