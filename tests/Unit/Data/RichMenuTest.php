<?php

declare(strict_types=1);

use Arga\LaravelLine\Data\RichMenu;

function richMenuPayload(): array
{
    return [
        'richMenuId' => 'richmenu-8dfdfc571eca39c0ffcd1f799519c5b5',
        'size' => ['width' => 2500, 'height' => 1686],
        'selected' => true,
        'name' => 'Main menu',
        'chatBarText' => 'Tap to open',
        'areas' => [
            [
                'bounds' => ['x' => 0, 'y' => 0, 'width' => 2500, 'height' => 1686],
                'action' => ['type' => 'postback', 'data' => 'action=buy&itemid=123'],
            ],
            [
                'bounds' => ['x' => 0, 'y' => 0, 'width' => 100, 'height' => 100],
                'action' => ['type' => 'uri', 'uri' => 'https://example.com'],
            ],
        ],
    ];
}

it('maps a rich menu', function () {
    $menu = RichMenu::fromArray(richMenuPayload());

    expect($menu->richMenuId)->toBe('richmenu-8dfdfc571eca39c0ffcd1f799519c5b5')
        ->and($menu->width)->toBe(2500)
        ->and($menu->height)->toBe(1686)
        ->and($menu->selected)->toBeTrue()
        ->and($menu->name)->toBe('Main menu')
        ->and($menu->chatBarText)->toBe('Tap to open')
        ->and($menu->areas)->toBe(richMenuPayload()['areas']);
});

it('maps a menu without areas', function () {
    $menu = RichMenu::fromArray([...richMenuPayload(), 'areas' => []]);

    expect($menu->areas)->toBe([]);
});

it('gives back the shape LINE sends', function () {
    expect(RichMenu::fromArray(richMenuPayload())->toArray())->toBe(richMenuPayload());
});

it('throws when an area is not an object', function () {
    RichMenu::fromArray([...richMenuPayload(), 'areas' => ['nope']]);
})->throws(InvalidArgumentException::class);

it('throws when a key is missing', function (array $remove) {
    $data = richMenuPayload();

    if (count($remove) === 2) {
        unset($data[$remove[0]][$remove[1]]);
    } else {
        unset($data[$remove[0]]);
    }

    RichMenu::fromArray($data);
})->with([
    'richMenuId' => [['richMenuId']],
    'size' => [['size']],
    'width' => [['size', 'width']],
    'height' => [['size', 'height']],
    'selected' => [['selected']],
    'name' => [['name']],
    'chatBarText' => [['chatBarText']],
    'areas' => [['areas']],
])->throws(InvalidArgumentException::class);
