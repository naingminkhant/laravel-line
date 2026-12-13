<?php

declare(strict_types=1);

use Arga\LaravelLine\Http\Controllers\LineWebhookController;
use Arga\LaravelLine\Tests\TestCase;
use Arga\LaravelLine\Webhook\SignatureValidator;
use Illuminate\Http\Request;
use Illuminate\Routing\Route as LaravelRoute;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Route;

it('registers a POST route to the webhook controller', function () {
    $route = Route::lineWebhook('line/webhook');

    expect($route->uri())->toBe('line/webhook')
        ->and($route->methods())->toContain('POST')
        ->and($route->getActionName())->toBe(LineWebhookController::class);
});

it('accepts another URI', function () {
    Route::lineWebhook('hooks/line');

    expect(app('router')->getRoutes()->match(Request::create('/hooks/line', 'POST'))->getActionName())->toBe(LineWebhookController::class);
});

it('defaults to line/webhook', function () {
    expect(Route::lineWebhook()->uri())->toBe('line/webhook');
});

it('returns a route that can be named', function () {
    $route = Route::lineWebhook('line/webhook');

    expect($route)->toBeInstanceOf(LaravelRoute::class);

    $route->name('line.webhook');

    expect(route('line.webhook', absolute: false))->toBe('/line/webhook');
});

it('answers 405 to GET', function () {
    Route::lineWebhook('line/webhook');

    $this->get('line/webhook')->assertStatus(405);
});

it('adds the macro to the router', function () {
    expect(Router::hasMacro('lineWebhook'))->toBeTrue();
});

it('shares one signature validator built from the config', function () {
    $validator = app(SignatureValidator::class);

    expect(app(SignatureValidator::class))->toBe($validator)
        ->and($validator->sign('body'))->toBe((new SignatureValidator(TestCase::CHANNEL_SECRET))->sign('body'));
});
