<?php

declare(strict_types=1);

use Arga\LaravelLine\Data\SentMessage;

it('is created from LINE sample data', function () {
    $message = SentMessage::fromArray(['id' => '461230966842064897', 'quoteToken' => 'IStG5h1Tz7b...']);

    expect($message->id)->toBe('461230966842064897')
        ->and($message->quoteToken)->toBe('IStG5h1Tz7b...');
});

it('turns an ID into a string', function (string|int $id) {
    expect(SentMessage::fromArray(['id' => $id])->id)->toBe('461230966842064');
})->with(['string' => '461230966842064', 'int' => 461230966842064]);

it('has no quote token when LINE sends none', function () {
    expect(SentMessage::fromArray(['id' => '1'])->quoteToken)->toBeNull();
});

it('turns back into LINE data', function () {
    expect((new SentMessage('1', 'token'))->toArray())->toBe(['id' => '1', 'quoteToken' => 'token'])
        ->and((new SentMessage('1'))->toArray())->toBe(['id' => '1']);
});

it('needs a valid ID and quote token', function (array $data) {
    SentMessage::fromArray($data);
})->throws(InvalidArgumentException::class)->with([
    'missing id' => [['quoteToken' => 'token']],
    'null id' => [['id' => null]],
    'array id' => [['id' => ['1']]],
    'float id' => [['id' => 1.5]],
    'int quote token' => [['id' => '1', 'quoteToken' => 5]],
]);
