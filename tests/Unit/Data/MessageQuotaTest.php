<?php

declare(strict_types=1);

use Arga\LaravelLine\Data\MessageQuota;
use Arga\LaravelLine\Enums\QuotaType;

it('is created from a limited quota', function () {
    $quota = MessageQuota::fromArray(['type' => 'limited', 'value' => 1000]);

    expect($quota->type)->toBe(QuotaType::Limited)
        ->and($quota->value)->toBe(1000)
        ->and($quota->isLimited())->toBeTrue();
});

it('is created from a quota without a limit', function () {
    $quota = MessageQuota::fromArray(['type' => 'none']);

    expect($quota->type)->toBe(QuotaType::None)
        ->and($quota->value)->toBeNull()
        ->and($quota->isLimited())->toBeFalse();
});

it('turns back into LINE data', function () {
    expect(MessageQuota::fromArray(['type' => 'limited', 'value' => 1000])->toArray())->toBe(['type' => 'limited', 'value' => 1000])
        ->and(MessageQuota::fromArray(['type' => 'none'])->toArray())->toBe(['type' => 'none']);
});

it('rejects an unknown type', function () {
    MessageQuota::fromArray(['type' => 'unlimited']);
})->throws(InvalidArgumentException::class, 'Unknown quota type [unlimited]');

it('rejects data that is missing keys or has the wrong types', function (array $data) {
    MessageQuota::fromArray($data);
})->throws(InvalidArgumentException::class)->with([
    'empty' => [[]],
    'missing type' => [['value' => 1000]],
    'type is an int' => [['type' => 1]],
    'value is a string' => [['type' => 'limited', 'value' => '1000']],
    'value is a float' => [['type' => 'limited', 'value' => 1.5]],
]);
