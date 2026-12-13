<?php

declare(strict_types=1);

use Arga\LaravelLine\Exceptions\InvalidConfigurationException;
use Arga\LaravelLine\Exceptions\InvalidSignatureException;
use Arga\LaravelLine\Exceptions\LineException;
use Arga\LaravelLine\Http\Middleware\VerifyLineWebhookSignature;
use Arga\LaravelLine\Tests\TestCase;
use Arga\LaravelLine\Webhook\SignatureValidator;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpKernel\Exception\HttpException;

const WEBHOOK_SIGNED_BODY = '{"destination":"U8e742f61d673b39c7fff3cecb7536ef0","events":[]}';

/**
 * @param  array<string, string>  $server
 */
function webhookSignedPost(string $body, array $server = []): TestResponse
{
    return test()->call('POST', 'signed', [], [], [], ['CONTENT_TYPE' => 'application/json', ...$server], $body);
}

beforeEach(function () {
    $this->ran = false;

    Route::post('signed', function () {
        $this->ran = true;

        return 'ok';
    })->middleware('line.signature');
});

it('lets a request with the right signature through', function () {
    $response = webhookSignedPost(WEBHOOK_SIGNED_BODY, ['HTTP_X_LINE_SIGNATURE' => 'tlqaZm3Y6Qw3qlqUPIsePd9EC8dD8JxmhSEZI0FET5E=']);

    expect($response->getStatusCode())->toBe(200)
        ->and($response->getContent())->toBe('ok');
});

it('signs with the configured secret', function () {
    expect(app(SignatureValidator::class)->sign(WEBHOOK_SIGNED_BODY))->toBe('tlqaZm3Y6Qw3qlqUPIsePd9EC8dD8JxmhSEZI0FET5E=');
});

it('answers 400 when the signature header is missing or empty', function (array $server) {
    webhookSignedPost(WEBHOOK_SIGNED_BODY, $server)->assertStatus(400);

    expect($this->ran)->toBeFalse();
})->with([
    'missing' => [[]],
    'empty' => [['HTTP_X_LINE_SIGNATURE' => '']],
]);

it('answers 401 when the signature does not match', function (string $body, string $signature) {
    webhookSignedPost($body, ['HTTP_X_LINE_SIGNATURE' => $signature])->assertStatus(401);

    expect($this->ran)->toBeFalse();
})->with([
    'wrong' => [WEBHOOK_SIGNED_BODY, 'bm90LXRoZS1zaWduYXR1cmU='],
    'tampered body' => [WEBHOOK_SIGNED_BODY.' ', 'tlqaZm3Y6Qw3qlqUPIsePd9EC8dD8JxmhSEZI0FET5E='],
    'another secret' => [WEBHOOK_SIGNED_BODY, (new SignatureValidator('another-secret'))->sign(WEBHOOK_SIGNED_BODY)],
]);

it('reads the header whatever its case', function () {
    $signature = (new SignatureValidator(TestCase::CHANNEL_SECRET))->sign(WEBHOOK_SIGNED_BODY);

    webhookSignedPost(WEBHOOK_SIGNED_BODY, ['HTTP_x_line_signature' => $signature])->assertOk();
});

it('answers 500 and does not run the route when the channel secret is missing', function (?string $secret) {
    config()->set('laravel-line.webhook.channel_secret', $secret);
    $signature = (new SignatureValidator(TestCase::CHANNEL_SECRET))->sign(WEBHOOK_SIGNED_BODY);

    webhookSignedPost(WEBHOOK_SIGNED_BODY, ['HTTP_X_LINE_SIGNATURE' => $signature])->assertStatus(500);
    // The secret is checked before the header.
    webhookSignedPost(WEBHOOK_SIGNED_BODY)->assertStatus(500);

    expect($this->ran)->toBeFalse();
})->with([null, '', '   ']);

it('names the setting when the channel secret is missing', function () {
    config()->set('laravel-line.webhook.channel_secret', null);
    $this->withoutExceptionHandling();

    try {
        webhookSignedPost(WEBHOOK_SIGNED_BODY);
    } catch (Throwable $e) {
        expect($e)->toBeInstanceOf(InvalidConfigurationException::class)
            ->and($e->getMessage())->toContain('laravel-line.webhook.channel_secret')->toContain('LINE_CHANNEL_SECRET');

        return;
    }

    $this->fail('No exception was thrown.');
});

it('throws a 400 exception for a missing header', function () {
    $this->withoutExceptionHandling();

    try {
        webhookSignedPost(WEBHOOK_SIGNED_BODY);
    } catch (Throwable $e) {
        expect($e)->toBeInstanceOf(InvalidSignatureException::class)
            ->and($e->getStatusCode())->toBe(400)
            ->and($e->getMessage())->toBe('The X-Line-Signature header is missing.');

        return;
    }

    $this->fail('No exception was thrown.');
});

it('throws a 401 exception for a wrong signature', function () {
    $this->withoutExceptionHandling();

    try {
        webhookSignedPost(WEBHOOK_SIGNED_BODY, ['HTTP_X_LINE_SIGNATURE' => 'wrong']);
    } catch (Throwable $e) {
        expect($e)->toBeInstanceOf(InvalidSignatureException::class)
            ->and($e->getStatusCode())->toBe(401)
            ->and($e->getMessage())->toBe('The X-Line-Signature header does not match the request body.');

        return;
    }

    $this->fail('No exception was thrown.');
});

it('has an invalid signature exception that is a LINE and an HTTP exception', function () {
    expect(InvalidSignatureException::missing())->toBeInstanceOf(LineException::class)->toBeInstanceOf(HttpException::class);
});

it('registers the line.signature alias', function () {
    expect(app('router')->getMiddleware()['line.signature'])->toBe(VerifyLineWebhookSignature::class);
});
