<?php

declare(strict_types=1);

use Arga\LaravelLine\Data\GroupSummary;

function groupSummaryPayload(): array
{
    return [
        'groupId' => 'Ca56f94637c',
        'groupName' => 'Group name',
        'pictureUrl' => 'https://profile.line-scdn.net/abcdefghijklmn',
    ];
}

it('builds from a full summary', function () {
    $summary = GroupSummary::fromArray(groupSummaryPayload());

    expect($summary->groupId)->toBe('Ca56f94637c')
        ->and($summary->groupName)->toBe('Group name')
        ->and($summary->pictureUrl)->toBe('https://profile.line-scdn.net/abcdefghijklmn');
});

it('builds without a picture', function () {
    $summary = GroupSummary::fromArray(['groupId' => 'C1', 'groupName' => 'Team']);

    expect($summary->pictureUrl)->toBeNull();
});

it('gives back LINE keys', function () {
    expect(GroupSummary::fromArray(groupSummaryPayload())->toArray())->toBe(groupSummaryPayload());
});

it('leaves out a null picture', function () {
    expect(GroupSummary::fromArray(['groupId' => 'C1', 'groupName' => 'Team'])->toArray())
        ->toBe(['groupId' => 'C1', 'groupName' => 'Team']);
});

it('throws when a required key is missing', function (string $key) {
    $data = groupSummaryPayload();
    unset($data[$key]);

    GroupSummary::fromArray($data);
})->with(['groupId', 'groupName'])->throws(InvalidArgumentException::class);

it('throws when a value has the wrong type', function (string $key, mixed $value) {
    GroupSummary::fromArray([...groupSummaryPayload(), $key => $value]);
})->with([
    ['groupId', 42],
    ['groupName', ['x']],
    ['pictureUrl', 1],
])->throws(InvalidArgumentException::class);
