<?php

declare(strict_types=1);

use Arga\LaravelLine\Contracts\LineManager;
use Arga\LaravelLine\Exceptions\InvalidConfigurationException;
use Arga\LaravelLine\Exceptions\LineApiException;
use Arga\LaravelLine\Exceptions\LineException;
use Arga\LaravelLine\Facades\LaravelLine;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

function caught(Closure $call): Throwable
{
    try {
        $call();
    } catch (Throwable $e) {
        return $e;
    }

    throw new RuntimeException('Nothing was thrown.');
}

it('turns an OAuth error into a LineApiException', function () {
    Http::fake(['api.line.me/*' => Http::response([
        'error' => 'invalid_grant',
        'error_description' => 'invalid authorization code',
    ], 400)]);

    $e = caught(fn () => LaravelLine::token('bad'));

    expect($e)->toBeInstanceOf(LineApiException::class)
        ->and($e->status)->toBe(400)
        ->and($e->error)->toBe('invalid_grant')
        ->and($e->errorDescription)->toBe('invalid authorization code')
        ->and($e->response)->toBeInstanceOf(Response::class)
        ->and($e->response->status())->toBe(400)
        ->and($e->getCode())->toBe(400)
        ->and($e->getMessage())->toContain('400', 'invalid_grant', 'invalid authorization code');
});

it('reads the message field of profile errors', function () {
    Http::fake(['api.line.me/v2/profile' => Http::response([
        'message' => 'Authentication failed. Confirm that the access token in the authorization header is valid.',
    ], 401)]);

    $e = caught(fn () => LaravelLine::profile('bad'));

    expect($e)->toBeInstanceOf(LineApiException::class)
        ->and($e->status)->toBe(401)
        ->and($e->error)->toBeNull()
        ->and($e->errorDescription)->toBe('Authentication failed. Confirm that the access token in the authorization header is valid.');
});

it('has no error details for an HTML 500', function () {
    Http::fake(['api.line.me/*' => Http::response('<html><body>Server error</body></html>', 500)]);

    $e = caught(fn () => app(LineManager::class)->verifyToken('t'));

    expect($e)->toBeInstanceOf(LineApiException::class)
        ->and($e->status)->toBe(500)
        ->and($e->error)->toBeNull()
        ->and($e->errorDescription)->toBeNull()
        ->and($e->getMessage())->toContain('500');
});

it('reports the documented verify errors', function () {
    Http::fake([
        'api.line.me/oauth2/v2.1/verify*' => Http::response(['error' => 'invalid_request', 'error_description' => 'The access token expired'], 400),
    ]);

    $e = caught(fn () => LaravelLine::verifyToken('old'));

    expect($e->error)->toBe('invalid_request')
        ->and($e->errorDescription)->toBe('The access token expired');
});

it('reports an invalid ID token', function () {
    Http::fake([
        'api.line.me/oauth2/v2.1/verify' => Http::response(['error' => 'invalid_request', 'error_description' => 'Invalid IdToken.'], 400),
    ]);

    expect(caught(fn () => LaravelLine::verifyIdToken('bad'))->errorDescription)->toBe('Invalid IdToken.');
});

it('throws for a 200 response that is not JSON', function () {
    Http::fake(['api.line.me/*' => Http::response('OK', 200)]);

    $e = caught(fn () => LaravelLine::profile('t'));

    expect($e)->toBeInstanceOf(LineApiException::class)
        ->and($e->status)->toBe(200)
        ->and($e->getPrevious())->toBeNull()
        ->and($e->getMessage())->toContain('unexpected response');
});

it('throws for a 200 JSON body missing a required key', function () {
    Http::fake(['api.line.me/*' => Http::response(['displayName' => 'Brown'], 200)]);

    $e = caught(fn () => LaravelLine::profile('t'));

    expect($e)->toBeInstanceOf(LineApiException::class)
        ->and($e->getPrevious())->toBeInstanceOf(InvalidArgumentException::class);
});

it('throws when revoking fails', function () {
    Http::fake(['api.line.me/oauth2/v2.1/revoke' => Http::response([
        'error' => 'invalid_request', 'error_description' => 'access token is invalid',
    ], 400)]);

    $e = caught(fn () => LaravelLine::revokeToken('bad'));

    expect($e)->toBeInstanceOf(LineApiException::class)
        ->and($e->errorDescription)->toBe('access token is invalid');
});

it('implements LineException on the package exceptions', function () {
    expect(is_subclass_of(LineApiException::class, LineException::class))->toBeTrue()
        ->and(is_subclass_of(InvalidConfigurationException::class, LineException::class))->toBeTrue();
});

it('lets connection failures through unwrapped', function () {
    Http::fake(fn () => throw new ConnectionException('timeout'));

    expect(fn () => LaravelLine::profile('t'))->toThrow(ConnectionException::class, 'timeout');
});
