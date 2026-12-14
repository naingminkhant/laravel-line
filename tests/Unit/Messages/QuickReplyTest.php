<?php

declare(strict_types=1);

use Arga\LaravelLine\Messages\Actions\MessageAction;
use Arga\LaravelLine\Messages\Actions\PostbackAction;
use Arga\LaravelLine\Messages\QuickReply;
use Illuminate\Contracts\Support\Arrayable;

it('starts empty', function () {
    $quickReply = QuickReply::make();

    expect($quickReply)->toBeInstanceOf(Arrayable::class)
        ->and($quickReply->isEmpty())->toBeTrue()
        ->and($quickReply->toArray())->toBe(['items' => []]);
});

it('adds an action and returns a new copy', function () {
    $empty = QuickReply::make();
    $one = $empty->addAction(MessageAction::make('Yes'));

    expect($one)->not->toBe($empty)
        ->and($empty->isEmpty())->toBeTrue()
        ->and($one->isEmpty())->toBeFalse()
        ->and($one->toArray())->toBe(['items' => [
            ['type' => 'action', 'action' => ['type' => 'message', 'label' => 'Yes', 'text' => 'Yes']],
        ]]);
});

it('keeps the order of the buttons', function () {
    $quickReply = QuickReply::make()
        ->addAction(MessageAction::make('One'))
        ->addAction(PostbackAction::make('Two', 'a=2'));

    expect(array_column(array_column($quickReply->toArray()['items'], 'action'), 'label'))->toBe(['One', 'Two']);
});

it('adds an icon', function () {
    $quickReply = QuickReply::make()->addAction(MessageAction::make('Yes'), 'https://example.com/icon.png');

    expect($quickReply->toArray()['items'][0]['imageUrl'])->toBe('https://example.com/icon.png');
});

it('leaves out the icon when none is given', function () {
    expect(QuickReply::make()->addAction(MessageAction::make('Yes'))->toArray()['items'][0])->not->toHaveKey('imageUrl');
});

it('rejects an icon that is not HTTPS', function (string $url) {
    QuickReply::make()->addAction(MessageAction::make('Yes'), $url);
})->throws(InvalidArgumentException::class)->with([
    'http' => ['http://example.com/icon.png'],
    'empty' => [''],
    'only the scheme' => ['https://'],
    'too long' => ['https://'.str_repeat('a', 1993)],
]);

it('accepts raw action arrays', function () {
    $quickReply = QuickReply::make()->addAction(['type' => 'camera', 'label' => 'Camera']);

    expect($quickReply->toArray()['items'])->toBe([
        ['type' => 'action', 'action' => ['type' => 'camera', 'label' => 'Camera']],
    ]);
});

it('accepts raw LINE items in the constructor', function () {
    $quickReply = new QuickReply([
        ['type' => 'action', 'imageUrl' => 'https://example.com/i.png', 'action' => ['type' => 'cameraRoll', 'label' => 'Roll']],
        ['action' => ['type' => 'location', 'label' => 'Where']],
    ]);

    expect($quickReply->toArray()['items'])->toBe([
        ['type' => 'action', 'action' => ['type' => 'cameraRoll', 'label' => 'Roll'], 'imageUrl' => 'https://example.com/i.png'],
        ['type' => 'action', 'action' => ['type' => 'location', 'label' => 'Where']],
    ]);
});

it('allows exactly 13 buttons', function () {
    $quickReply = QuickReply::make();

    foreach (range(1, QuickReply::MAX_ITEMS) as $i) {
        $quickReply = $quickReply->addAction(MessageAction::make("B$i"));
    }

    expect($quickReply->items)->toHaveCount(13);
});

it('rejects a 14th button', function () {
    $quickReply = QuickReply::make();

    foreach (range(1, QuickReply::MAX_ITEMS) as $i) {
        $quickReply = $quickReply->addAction(MessageAction::make("B$i"));
    }

    $quickReply->addAction(MessageAction::make('One too many'));
})->throws(InvalidArgumentException::class, 'at most 13 buttons');

it('rejects too many raw items in the constructor', function () {
    $item = ['action' => ['type' => 'camera', 'label' => 'C']];

    new QuickReply(array_fill(0, 14, $item));
})->throws(InvalidArgumentException::class, 'at most 13 buttons');

it('accepts a label of 20 characters and rejects 21', function () {
    $twenty = str_repeat('a', QuickReply::MAX_LABEL_LENGTH);

    expect(QuickReply::make()->addAction(['type' => 'camera', 'label' => $twenty])->isEmpty())->toBeFalse()
        ->and(QuickReply::make()->addAction(['type' => 'camera', 'label' => str_repeat('あ', 20)])->isEmpty())->toBeFalse();

    QuickReply::make()->addAction(['type' => 'camera', 'label' => $twenty.'a']);
})->throws(InvalidArgumentException::class, '1 to 20 characters');

it('rejects a multibyte label over 20 characters', function () {
    QuickReply::make()->addAction(['type' => 'camera', 'label' => str_repeat('あ', 21)]);
})->throws(InvalidArgumentException::class, '1 to 20 characters');

it('rejects a missing or bad label', function (array $action) {
    QuickReply::make()->addAction($action);
})->throws(InvalidArgumentException::class, '1 to 20 characters')->with([
    'missing' => [['type' => 'camera']],
    'empty' => [['type' => 'camera', 'label' => '']],
    'blank' => [['type' => 'camera', 'label' => '  ']],
    'not a string' => [['type' => 'camera', 'label' => 5]],
]);

it('rejects a missing or bad action type', function (mixed $item) {
    new QuickReply([$item]);
})->throws(InvalidArgumentException::class, 'needs an action with a "type"')->with([
    'no action' => [['type' => 'action']],
    'action not an array' => [['action' => 'camera']],
    'no type' => [['action' => ['label' => 'X']]],
    'empty type' => [['action' => ['type' => '', 'label' => 'X']]],
    'non-string type' => [['action' => ['type' => 1, 'label' => 'X']]],
    'item not an array' => ['nope'],
]);

it('rejects a raw item icon that is not a string', function () {
    new QuickReply([['action' => ['type' => 'camera', 'label' => 'C'], 'imageUrl' => 5]]);
})->throws(InvalidArgumentException::class, 'must be a string');

it('rejects a raw item icon that is not HTTPS', function () {
    new QuickReply([['action' => ['type' => 'camera', 'label' => 'C'], 'imageUrl' => 'http://example.com/i.png']]);
})->throws(InvalidArgumentException::class, 'HTTPS');
