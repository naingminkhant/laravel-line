<?php

declare(strict_types=1);

use Arga\LaravelLine\Exceptions\InvalidConfigurationException;
use Arga\LaravelLine\Webhook\SignatureValidator;

const WEBHOOK_UNIT_SECRET = 'test-messaging-channel-secret';
const WEBHOOK_UNIT_BODY = '{"destination":"U8e742f61d673b39c7fff3cecb7536ef0","events":[]}';
const WEBHOOK_UNIT_SIGNATURE = 'tlqaZm3Y6Qw3qlqUPIsePd9EC8dD8JxmhSEZI0FET5E=';

it('signs a body like LINE does', function () {
    expect((new SignatureValidator(WEBHOOK_UNIT_SECRET))->sign(WEBHOOK_UNIT_BODY))->toBe(WEBHOOK_UNIT_SIGNATURE);
});

it('accepts the signature of the body', function () {
    expect((new SignatureValidator(WEBHOOK_UNIT_SECRET))->isValid(WEBHOOK_UNIT_BODY, WEBHOOK_UNIT_SIGNATURE))->toBeTrue();
});

it('rejects a signature that does not belong to the body', function (string $body, ?string $signature) {
    expect((new SignatureValidator(WEBHOOK_UNIT_SECRET))->isValid($body, $signature))->toBeFalse();
})->with([
    'tampered body' => [WEBHOOK_UNIT_BODY.' ', WEBHOOK_UNIT_SIGNATURE],
    'wrong signature' => [WEBHOOK_UNIT_BODY, 'bm90LXRoZS1zaWduYXR1cmU='],
    'null signature' => [WEBHOOK_UNIT_BODY, null],
    'empty signature' => [WEBHOOK_UNIT_BODY, ''],
]);

it('rejects a signature made with another secret', function () {
    $signature = (new SignatureValidator('another-secret'))->sign(WEBHOOK_UNIT_BODY);

    expect((new SignatureValidator(WEBHOOK_UNIT_SECRET))->isValid(WEBHOOK_UNIT_BODY, $signature))->toBeFalse();
});

it('refuses to work without a channel secret', function (?string $secret) {
    $validator = new SignatureValidator($secret);

    expect(fn () => $validator->sign(WEBHOOK_UNIT_BODY))->toThrow(InvalidConfigurationException::class, 'LINE_CHANNEL_SECRET')
        ->and(fn () => $validator->isValid(WEBHOOK_UNIT_BODY, WEBHOOK_UNIT_SIGNATURE))->toThrow(InvalidConfigurationException::class)
        ->and(fn () => $validator->isValid(WEBHOOK_UNIT_BODY, null))->toThrow(InvalidConfigurationException::class);
})->with([
    'null' => [null],
    'empty' => [''],
    'whitespace' => ['   '],
]);
