<?php

declare(strict_types=1);

use Arga\LaravelLine\Data\QuotaConsumption;

it('is created from LINE sample data', function () {
    expect(QuotaConsumption::fromArray(['totalUsage' => 500])->totalUsage)->toBe(500);
});

it('accepts zero usage', function () {
    expect(QuotaConsumption::fromArray(['totalUsage' => 0])->totalUsage)->toBe(0);
});

it('turns back into LINE data', function () {
    expect((new QuotaConsumption(500))->toArray())->toBe(['totalUsage' => 500]);
});

it('rejects data that is missing keys or has the wrong types', function (array $data) {
    QuotaConsumption::fromArray($data);
})->throws(InvalidArgumentException::class)->with([
    'empty' => [[]],
    'null' => [['totalUsage' => null]],
    'string' => [['totalUsage' => '500']],
    'float' => [['totalUsage' => 5.5]],
]);
