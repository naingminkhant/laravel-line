<?php

declare(strict_types=1);

use Arga\LaravelLine\Data\Source;

it('parses a user source', function () {
    $source = Source::fromArray(['type' => 'user', 'userId' => 'U1']);

    expect($source->type)->toBe('user')
        ->and($source->userId)->toBe('U1')
        ->and($source->groupId)->toBeNull()
        ->and($source->roomId)->toBeNull()
        ->and($source->isUser())->toBeTrue()
        ->and($source->isGroup())->toBeFalse()
        ->and($source->isRoom())->toBeFalse();
});

it('parses a group source', function () {
    $source = Source::fromArray(['type' => 'group', 'groupId' => 'C1', 'userId' => 'U1']);

    expect($source->groupId)->toBe('C1')
        ->and($source->userId)->toBe('U1')
        ->and($source->isGroup())->toBeTrue()
        ->and($source->isUser())->toBeFalse()
        ->and($source->isRoom())->toBeFalse();
});

it('parses a room source', function () {
    $source = Source::fromArray(['type' => 'room', 'roomId' => 'R1']);

    expect($source->roomId)->toBe('R1')
        ->and($source->userId)->toBeNull()
        ->and($source->isRoom())->toBeTrue()
        ->and($source->isGroup())->toBeFalse();
});

it('gives the ID to answer to', function (Source $source, ?string $id) {
    expect($source->id())->toBe($id);
})->with([
    'group wins over room and user' => [new Source('group', 'U1', 'C1', 'R1'), 'C1'],
    'room wins over user' => [new Source('room', 'U1', null, 'R1'), 'R1'],
    'user' => [new Source('user', 'U1'), 'U1'],
    'none' => [new Source('user'), null],
]);

it('is lenient about missing and wrong values', function (array $data) {
    $source = Source::fromArray($data);

    expect($source->type)->toBe('')
        ->and($source->userId)->toBeNull()
        ->and($source->groupId)->toBeNull()
        ->and($source->roomId)->toBeNull()
        ->and($source->id())->toBeNull();
})->with([
    'empty' => [[]],
    'wrong types' => [['type' => 5, 'userId' => ['U1'], 'groupId' => 12, 'roomId' => true]],
    'nulls' => [['type' => null, 'userId' => null]],
    'empty strings' => [['type' => '', 'userId' => '', 'groupId' => '', 'roomId' => '']],
]);

it('leaves out IDs that are not set when turned into an array', function () {
    expect((new Source('group', 'U1', 'C1'))->toArray())->toBe(['type' => 'group', 'userId' => 'U1', 'groupId' => 'C1'])
        ->and((new Source('user'))->toArray())->toBe(['type' => 'user']);
});
